<?php

use App\Enums\CompanyUserRole;
use App\Enums\ProductStatus;
use App\Models\Company;
use App\Models\ContentReport;
use App\Models\Page;
use App\Models\Product;
use App\Models\User;
use App\Models\UserBlock;
use App\Services\MessagingService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Mail::fake();
});

function sfCompany(): array
{
    $company = Company::factory()->publiclyVisible()->create();
    $staff = User::factory()->create();
    $company->users()->attach($staff, ['role' => CompanyUserRole::Owner->value, 'is_primary' => true]);

    return [$company, $staff];
}

it('redirects guests away from the safety routes', function () {
    $other = User::factory()->create();

    $this->get('/safety/report?type=user&id=1')->assertRedirect();
    $this->post('/safety/report', [])->assertRedirect();
    $this->post("/safety/block/{$other->id}")->assertRedirect();
    $this->delete("/safety/block/{$other->id}")->assertRedirect();
});

it('renders the report form for each kind with the reason list', function () {
    [$company, $staff] = sfCompany();
    $buyer = User::factory()->create();
    $product = Product::factory()->create(['company_id' => $company->id, 'status' => ProductStatus::Active]);
    $conversation = app(MessagingService::class)->start($buyer, $company);

    $targets = [
        'company' => $company->id,
        'product' => $product->id,
        'user' => $staff->id,
        'conversation' => $conversation->id,
    ];

    foreach ($targets as $type => $id) {
        $this->actingAs($buyer)->get(route('safety.report.create', ['type' => $type, 'id' => $id]))
            ->assertOk()
            ->assertSee('Spam or unwanted promotion')
            ->assertSee('Illegal timber or illegal content')
            ->assertSee('name="reason"', false);
    }

    $this->actingAs($buyer)->get(route('safety.report.create', ['type' => 'bogus', 'id' => 1]))->assertNotFound();
});

it('stores a report through the service and flashes thanks, idempotently', function () {
    [$company] = sfCompany();
    $buyer = User::factory()->create();

    $payload = ['type' => 'company', 'id' => $company->id, 'reason' => 'fraud', 'note' => 'Looks like a scam'];

    $this->actingAs($buyer)->post(route('safety.report.store'), $payload)
        ->assertRedirect()
        ->assertSessionHas('status', 'Thank you. Our team will review this report.');
    $this->actingAs($buyer)->post(route('safety.report.store'), $payload)->assertRedirect();

    expect(ContentReport::where('reporter_id', $buyer->id)->count())->toBe(1);

    $this->actingAs($buyer)->post(route('safety.report.store'), ['reason' => 'nope'] + $payload)
        ->assertSessionHasErrors('reason');
    $this->actingAs($buyer)->post(route('safety.report.store'), ['note' => str_repeat('x', 1001)] + $payload)
        ->assertSessionHasErrors('note');
});

it('round-trips block and unblock', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();

    $this->actingAs($a)->post(route('safety.block', $b), ['return' => '/account/settings'])
        ->assertRedirect('/account/settings');
    expect(UserBlock::where('blocker_id', $a->id)->where('blocked_id', $b->id)->exists())->toBeTrue();

    $this->actingAs($a)->delete(route('safety.unblock', $b))->assertRedirect();
    expect(UserBlock::count())->toBe(0);

    $this->actingAs($a)->post(route('safety.block', $a))->assertStatus(422);
});

it('lists blocked users in settings and unblocks them', function () {
    $a = User::factory()->create();
    $b = User::factory()->create(['name' => 'Blocked Bertrand']);
    UserBlock::create(['blocker_id' => $a->id, 'blocked_id' => $b->id]);

    $this->actingAs($a)->get(route('account.settings'))
        ->assertOk()
        ->assertSee('Blocked users')
        ->assertSee('Blocked Bertrand');

    $this->actingAs($a)->delete(route('safety.unblock', $b), ['return' => '/account/settings']);

    $this->actingAs($a)->get(route('account.settings'))->assertDontSee('Blocked Bertrand');
});

it('shows the report link on product and company pages to other users only', function () {
    [$company, $staff] = sfCompany();
    $product = Product::factory()->create(['company_id' => $company->id, 'status' => ProductStatus::Active]);
    $buyer = User::factory()->create();

    $this->get(route('products.show', $product))->assertOk()->assertDontSee('Report this listing');

    $this->actingAs($buyer)->get(route('products.show', $product))
        ->assertOk()->assertSee('Report this listing');
    $this->actingAs($buyer)->get(route('companies.show', $company->slug))
        ->assertOk()->assertSee('Report this company');

    $this->actingAs($staff)->get(route('products.show', $product))->assertDontSee('Report this listing');
    $this->actingAs($staff)->get(route('companies.show', $company->slug))->assertDontSee('Report this company');
});

it('shows block and report controls in the conversation, report only on received messages', function () {
    [$company, $staff] = sfCompany();
    $buyer = User::factory()->create();
    $service = app(MessagingService::class);
    $conversation = $service->start($buyer, $company);
    $theirs = $service->post($conversation, $staff, 'hello from supplier');
    $mine = $service->post($conversation, $buyer, 'hello from buyer');

    $html = $this->actingAs($buyer)->get(route('account.messages.show', $conversation))
        ->assertOk()
        ->assertSee('Report conversation')
        ->assertSee('Block user')
        ->getContent();

    expect($html)->toContain('type=message&amp;id='.$theirs->id)
        ->not->toContain('type=message&amp;id='.$mine->id);
});

it('adds the acceptable use section to the terms page idempotently', function () {
    Page::create([
        'slug' => 'terms', 'title' => 'Terms of Service', 'h1' => 'Terms of Service', 'template' => 'legal',
        'is_published' => true,
        'data' => ['blocks' => [['type' => 'paragraph', 'content' => 'Old terms.']]],
    ]);

    $migration = require database_path('migrations/2026_10_06_210000_add_acceptable_use_to_terms_page.php');
    $migration->up();
    $migration->up();

    $this->get('/terms')->assertOk()
        ->assertSee('Acceptable use and reporting')
        ->assertSee('info@cameroontimberhub.com');

    expect(substr_count(json_encode(Page::where('slug', 'terms')->first()->data), 'Acceptable use and reporting'))->toBe(1);
});

it('does nothing in the terms migration when the page is missing', function () {
    $migration = require database_path('migrations/2026_10_06_210000_add_acceptable_use_to_terms_page.php');
    $migration->up();

    expect(Page::where('slug', 'terms')->exists())->toBeFalse();
});

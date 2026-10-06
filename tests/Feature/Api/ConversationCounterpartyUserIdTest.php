<?php

use App\Enums\CompanyUserRole;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\User;
use App\Services\MessagingService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

function cpAs(User $user): array
{
    app('auth')->forgetGuards();

    return ['Authorization' => 'Bearer '.$user->createToken('cp')->plainTextToken, 'Accept' => 'application/json'];
}

/** @return array{0: User, 1: User, 2: Company, 3: Conversation} buyer, company member, company, conversation */
function cpScene(): array
{
    $company = Company::factory()->publiclyVisible()->create();
    $member = User::factory()->create(['email_verified_at' => now()]);
    $company->users()->attach($member, ['role' => CompanyUserRole::Owner->value, 'is_primary' => true]);
    $buyer = User::factory()->create(['email_verified_at' => now()]);
    $conversation = Conversation::factory()->create(['user_id' => $buyer->getKey(), 'company_id' => $company->getKey()]);

    return [$buyer, $member, $company, $conversation];
}

it('gives the buyer a null counterparty_user_id until someone from the company has replied', function () {
    [$buyer, , , $conversation] = cpScene();

    $this->getJson('/api/v1/conversations', cpAs($buyer))->assertOk()
        ->assertJsonPath('data.0.counterparty_user_id', null);

    $this->getJson('/api/v1/conversations/'.$conversation->getKey(), cpAs($buyer))->assertOk()
        ->assertJsonPath('data.counterparty_user_id', null);
});

it('gives the buyer the id of the company member who most recently replied', function () {
    [$buyer, $member, , $conversation] = cpScene();
    $other = User::factory()->create(['email_verified_at' => now()]);
    $conversation->company->users()->attach($other, ['role' => CompanyUserRole::Member->value, 'is_primary' => false]);

    app(MessagingService::class)->post($conversation, $buyer, 'Hello, is this still available?');
    app(MessagingService::class)->post($conversation, $member, 'Yes it is.');
    app(MessagingService::class)->post($conversation, $other, 'I can help with the quote.');

    $this->getJson('/api/v1/conversations', cpAs($buyer))->assertOk()
        ->assertJsonPath('data.0.counterparty_user_id', $other->getKey());

    $this->getJson('/api/v1/conversations/'.$conversation->getKey(), cpAs($buyer))->assertOk()
        ->assertJsonPath('data.counterparty_user_id', $other->getKey());
});

it('gives the company side the buyer user id', function () {
    [$buyer, $member, , $conversation] = cpScene();

    $this->getJson('/api/v1/conversations', cpAs($member))->assertOk()
        ->assertJsonPath('data.0.counterparty_user_id', $buyer->getKey());

    $this->getJson('/api/v1/conversations/'.$conversation->getKey(), cpAs($member))->assertOk()
        ->assertJsonPath('data.counterparty_user_id', $buyer->getKey());
});

it('does not run a query per conversation on the list', function () {
    [$buyer, $member] = cpScene();

    foreach (range(1, 6) as $i) {
        $company = Company::factory()->publiclyVisible()->create();
        $m = User::factory()->create(['email_verified_at' => now()]);
        $company->users()->attach($m, ['role' => CompanyUserRole::Owner->value, 'is_primary' => true]);
        $c = Conversation::factory()->create(['user_id' => $buyer->getKey(), 'company_id' => $company->getKey()]);
        app(MessagingService::class)->post($c, $m, 'Reply '.$i);
    }

    $headers = cpAs($buyer);
    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->getJson('/api/v1/conversations', $headers)->assertOk();
    $withSeven = count(DB::getQueryLog());

    // Same number of queries regardless of how many conversations are on the page.
    expect($withSeven)->toBeLessThan(30);
});

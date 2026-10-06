<?php

use App\Enums\CompanyStatus;
use App\Enums\ProductStatus;
use App\Enums\RfqStatus;
use App\Models\Company;
use App\Models\CompanyInquiry;
use App\Models\Product;
use App\Models\Rfq;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/StaffAdminHelpers.php';

beforeEach(function () {
    staffAdminSeed();
    Mail::fake();
});

function staffModProduct(array $overrides = []): Product
{
    return Product::factory()->draft()->create(array_merge([
        'company_id' => Company::factory()->verified(),
        'description' => 'A long enough description for the publishing quality minimum.',
        'primary_image_path' => 'products/demo.jpg',
    ], $overrides));
}

/* --------------------------------------------------------------- lists */

it('lists products, inquiries and rfqs paginated and filtered by status with bounded queries', function () {
    $staff = staffAdminUser('super_admin');
    $headers = staffAdminBearer($staff);

    Product::factory()->draft()->count(3)->create();
    Product::factory()->active()->count(2)->create();
    CompanyInquiry::factory()->count(3)->create();
    CompanyInquiry::factory()->create(['status' => 'spam']);
    Rfq::factory()->count(3)->create();
    Rfq::factory()->spam()->create();

    $this->getJson('/api/v1/staff/moderation/products?status=draft&per_page=2', $headers)
        ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.total', 3)
        ->assertJsonStructure(['data' => [['id', 'name', 'company', 'status', 'needs_review']]]);
    $this->getJson('/api/v1/staff/moderation/inquiries?status=new', $headers)->assertOk()->assertJsonPath('meta.total', 3);
    $this->getJson('/api/v1/staff/moderation/inquiries?status=spam', $headers)->assertOk()->assertJsonPath('meta.total', 1);
    $this->getJson('/api/v1/staff/moderation/rfqs?status=new', $headers)->assertOk()->assertJsonPath('meta.total', 3)
        ->assertJsonStructure(['data' => [['id', 'reference_code', 'buyer_name', 'status', 'spam_score', 'requested']]]);
    $this->getJson('/api/v1/staff/moderation/rfqs?status=bogus', $headers)->assertStatus(422);
    $this->getJson('/api/v1/staff/moderation/widgets', $headers)->assertNotFound();

    foreach (['products', 'inquiries', 'rfqs'] as $kind) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson("/api/v1/staff/moderation/{$kind}?per_page=50", $headers)->assertOk();
        $few = count(DB::getQueryLog());

        match ($kind) {
            'products' => Product::factory()->draft()->count(8)->create(),
            'inquiries' => CompanyInquiry::factory()->count(8)->create(),
            'rfqs' => Rfq::factory()->count(8)->create(),
        };

        DB::flushQueryLog();
        $this->getJson("/api/v1/staff/moderation/{$kind}?per_page=50", $headers)->assertOk();
        expect(count(DB::getQueryLog()))->toBe($few, "{$kind} list is N+1");
    }
});

it('keeps list permissions per kind', function () {
    // moderator: products.manage + inquiries.review, but NOT rfqs.triage.
    $staff = staffAdminUser('moderator');
    $headers = staffAdminBearer($staff);

    $this->getJson('/api/v1/staff/moderation/products', $headers)->assertOk();
    $this->getJson('/api/v1/staff/moderation/inquiries', $headers)->assertOk();
    $this->getJson('/api/v1/staff/moderation/rfqs', $headers)->assertForbidden()->assertJsonPath('error.code', 'permission_denied');
});

/* ------------------------------------------------------------ inquiries */

it('approves, rejects and spams inquiries logging the staff actor', function () {
    $staff = staffAdminUser('moderator');
    $headers = staffAdminBearer($staff);
    [$a, $b, $c] = [CompanyInquiry::factory()->create(), CompanyInquiry::factory()->create(), CompanyInquiry::factory()->create()];

    $this->postJson("/api/v1/staff/moderation/inquiries/{$a->id}/approve", [], $headers)
        ->assertOk()->assertJsonPath('data.status', 'approved');
    $this->postJson("/api/v1/staff/moderation/inquiries/{$b->id}/reject", ['reason' => 'Not a genuine enquiry.'], $headers)
        ->assertOk()->assertJsonPath('data.status', 'rejected');
    $this->postJson("/api/v1/staff/moderation/inquiries/{$c->id}/spam", [], $headers)
        ->assertOk()->assertJsonPath('data.status', 'spam');

    $log = Activity::query()->where('log_name', 'inquiry')->where('subject_id', $b->id)->latest('id')->first();
    expect($log->causer_id)->toBe($staff->id)->and($log->properties['reason'])->toBe('Not a genuine enquiry.');
    expect(Activity::query()->where('log_name', 'inquiry')->where('causer_id', $staff->id)->count())->toBe(3);
});

it('refuses illegal inquiry transitions with 422 invalid_transition', function () {
    $staff = staffAdminUser('moderator');
    $inquiry = CompanyInquiry::factory()->create(['status' => 'closed']);

    $this->postJson("/api/v1/staff/moderation/inquiries/{$inquiry->id}/approve", [], staffAdminBearer($staff))
        ->assertStatus(422)->assertJsonPath('error.code', 'invalid_transition');
    expect($inquiry->fresh()->status)->toBe(RfqStatus::Closed);
});

/* ----------------------------------------------------------------- rfqs */

it('approves, rejects and spams RFQs logging the staff actor', function () {
    $staff = staffAdminUser('admin');
    $headers = staffAdminBearer($staff);
    [$a, $b, $c] = [Rfq::factory()->verified()->create(), Rfq::factory()->create(), Rfq::factory()->create()];

    $this->postJson("/api/v1/staff/moderation/rfqs/{$a->id}/approve", [], $headers)
        ->assertOk()->assertJsonPath('data.status', 'approved')->assertJsonStructure(['data' => ['auto_routed_to']]);
    $this->postJson("/api/v1/staff/moderation/rfqs/{$b->id}/reject", ['reason' => 'Out of scope for the platform.'], $headers)
        ->assertOk()->assertJsonPath('data.status', 'rejected');
    $this->postJson("/api/v1/staff/moderation/rfqs/{$c->id}/spam", [], $headers)
        ->assertOk()->assertJsonPath('data.status', 'spam')->assertJsonPath('data.is_spam', true);

    $log = Activity::query()->where('log_name', 'rfq')->where('subject_id', $b->id)->latest('id')->first();
    expect($log->causer_id)->toBe($staff->id)->and($log->properties['reason'])->toBe('Out of scope for the platform.');
    expect(Activity::query()->where('log_name', 'rfq')->where('causer_id', $staff->id)->count())->toBe(3);
});

it('refuses illegal RFQ transitions with 422 invalid_transition', function () {
    $staff = staffAdminUser('admin');
    $rfq = Rfq::factory()->create(['status' => RfqStatus::Closed]);

    $this->postJson("/api/v1/staff/moderation/rfqs/{$rfq->id}/spam", [], staffAdminBearer($staff))
        ->assertStatus(422)->assertJsonPath('error.code', 'invalid_transition');
    expect($rfq->fresh()->status)->toBe(RfqStatus::Closed);
});

it('requires a reason for reject on inquiries and rfqs', function (string $kind) {
    $staff = staffAdminUser('admin');
    $record = $kind === 'rfqs' ? Rfq::factory()->create() : CompanyInquiry::factory()->create();
    $headers = staffAdminBearer($staff);

    $this->postJson("/api/v1/staff/moderation/{$kind}/{$record->id}/reject", [], $headers)
        ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['reason']]]);
    $this->postJson("/api/v1/staff/moderation/{$kind}/{$record->id}/reject", ['reason' => 'nope'], $headers)->assertStatus(422);

    expect($record->fresh()->status)->toBe(RfqStatus::New);
})->with(['inquiries', 'rfqs']);

it('404s unknown moderation records and unsupported kind/action combinations', function () {
    $staff = staffAdminUser('super_admin');
    $headers = staffAdminBearer($staff);

    $this->postJson('/api/v1/staff/moderation/rfqs/999999/approve', [], $headers)->assertNotFound();
    $this->postJson('/api/v1/staff/moderation/inquiries/999999/spam', [], $headers)->assertNotFound();
    $this->postJson('/api/v1/staff/moderation/products/999999/publish', [], $headers)->assertNotFound();
    $this->postJson('/api/v1/staff/moderation/products/1/approve', [], $headers)->assertNotFound();
    $this->postJson('/api/v1/staff/moderation/rfqs/1/publish', [], $headers)->assertNotFound();
});

/* ------------------------------------------------------------- products */

it('publishes a draft product through the shared publishing rules and logs it', function () {
    $staff = staffAdminUser('moderator');
    $product = staffModProduct(['needs_review' => true]);

    $this->postJson("/api/v1/staff/moderation/products/{$product->id}/publish", [], staffAdminBearer($staff))
        ->assertOk()->assertJsonPath('data.status', 'active')->assertJsonPath('data.needs_review', false);

    expect($product->fresh()->status)->toBe(ProductStatus::Active);
    $log = Activity::query()->where('event', 'product_published')->where('subject_id', $product->id)->first();
    expect($log)->not->toBeNull()->and($log->causer_id)->toBe($staff->id);
});

it('unpublishes an active product and logs it', function () {
    $staff = staffAdminUser('moderator');
    $product = staffModProduct(['status' => ProductStatus::Active]);

    $this->postJson("/api/v1/staff/moderation/products/{$product->id}/unpublish", [], staffAdminBearer($staff))
        ->assertOk()->assertJsonPath('data.status', 'draft');

    expect($product->fresh()->status)->toBe(ProductStatus::Draft);
    expect(Activity::query()->where('event', 'product_unpublished')->where('causer_id', $staff->id)->exists())->toBeTrue();
});

it('refuses illegal product transitions with 422 invalid_transition', function (string $action, ProductStatus $from) {
    $staff = staffAdminUser('moderator');
    $product = staffModProduct(['status' => $from]);

    $this->postJson("/api/v1/staff/moderation/products/{$product->id}/{$action}", [], staffAdminBearer($staff))
        ->assertStatus(422)->assertJsonPath('error.code', 'invalid_transition');
    expect($product->fresh()->status)->toBe($from);
})->with([
    'publish active' => ['publish', ProductStatus::Active],
    'publish archived' => ['publish', ProductStatus::Archived],
    'unpublish draft' => ['unpublish', ProductStatus::Draft],
    'unpublish archived' => ['unpublish', ProductStatus::Archived],
]);

it('enforces the listing quality minimum when publishing (422 with field errors)', function () {
    $staff = staffAdminUser('moderator');
    $product = staffModProduct(['description' => 'Too short', 'primary_image_path' => null]);

    $this->postJson("/api/v1/staff/moderation/products/{$product->id}/publish", [], staffAdminBearer($staff))
        ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonStructure(['error' => ['details' => ['description', 'primary_image_path']]]);
    expect($product->fresh()->status)->toBe(ProductStatus::Draft);
});

it('refuses to publish a product of a suspended company (409)', function () {
    $staff = staffAdminUser('moderator');
    $product = staffModProduct(['company_id' => Company::factory()->status(CompanyStatus::Suspended)]);

    $this->postJson("/api/v1/staff/moderation/products/{$product->id}/publish", [], staffAdminBearer($staff))
        ->assertStatus(409)->assertJsonPath('error.code', 'company_cannot_publish');
    expect($product->fresh()->status)->toBe(ProductStatus::Draft);
});

it('lets verification officers publish agent-sourced products only', function () {
    // verification_officer has agent-submissions.moderate but not products.manage.
    $staff = staffAdminUser('verification_officer');
    $headers = staffAdminBearer($staff);
    $agent = staffModProduct(['source' => 'agent:hermes']);
    $regular = staffModProduct();

    $this->postJson("/api/v1/staff/moderation/products/{$agent->id}/publish", [], $headers)->assertOk();
    $this->postJson("/api/v1/staff/moderation/products/{$regular->id}/publish", [], $headers)
        ->assertForbidden()->assertJsonPath('error.code', 'permission_denied');
    expect($regular->fresh()->status)->toBe(ProductStatus::Draft);
});

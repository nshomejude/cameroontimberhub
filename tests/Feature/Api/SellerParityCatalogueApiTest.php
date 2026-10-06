<?php

use App\Enums\CompanyStatus;
use App\Enums\ProductStatus;
use App\Models\Company;
use App\Models\CompanyGallery;
use App\Models\Product;
use App\Models\Species;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/SellerParityHelpers.php';

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Mail::fake();
    Storage::fake('documents');
    Storage::fake('public');
});

/** @return array{0: User, 1: Company, 2: Product} */
function parityCatalogue(string $role = 'owner', array $product = []): array
{
    $company = Company::factory()->publiclyVisible()->create();
    $user = User::factory()->create();
    $company->users()->attach($user, ['role' => $role, 'is_primary' => true]);
    $p = Product::factory()->for($company)->create($product);

    return [$user, $company, $p];
}

/* -------------------------------------------------- BC8 product documents */

it('requires a token and a company for product documents', function () {
    [, , $p] = parityCatalogue();

    $this->getJson("/api/v1/supplier/products/{$p->id}/documents")->assertUnauthorized();
    $this->postJson("/api/v1/supplier/products/{$p->id}/documents")->assertUnauthorized();
    $this->deleteJson("/api/v1/supplier/products/{$p->id}/documents/1")->assertUnauthorized();

    $buyer = User::factory()->create();
    $this->getJson("/api/v1/supplier/products/{$p->id}/documents", sellerAs($buyer))->assertForbidden();
});

it('uploads, lists, downloads and deletes a product document without leaking the path', function () {
    [$user, , $p] = parityCatalogue();

    $res = $this->post("/api/v1/supplier/products/{$p->id}/documents", [
        'kind' => 'fsc_pefc',
        'file' => UploadedFile::fake()->create('fsc-cert.pdf', 300, 'application/pdf'),
        'issuer' => 'FSC',
        'issued_at' => now()->subMonth()->toDateString(),
        'expires_at' => now()->addYear()->toDateString(),
    ], sellerAs($user))
        ->assertCreated()
        ->assertJsonPath('data.kind', 'fsc_pefc')
        ->assertJsonPath('data.kind_label', 'FSC / PEFC certificate')
        ->assertJsonPath('data.original_filename', 'fsc-cert.pdf')
        ->assertJsonPath('data.verification_status', 'unverified')
        ->assertJsonPath('data.is_expired', false);

    expect($res->getContent())->not->toContain('storage_path')->not->toContain('products\\/documents');
    $id = $res->json('data.id');
    $doc = $p->documents()->findOrFail($id);
    expect($doc->disk)->toBe('documents')
        ->and($doc->uploaded_by)->toBe($user->id)
        ->and($doc->storage_path)->toStartWith('products/documents/')
        ->and($doc->storage_path)->not->toContain('fsc-cert');
    Storage::disk('documents')->assertExists($doc->storage_path);

    $this->getJson("/api/v1/supplier/products/{$p->id}/documents", sellerAs($user))
        ->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.download_path', "supplier/products/{$p->id}/documents/{$id}/download")
        ->assertJsonCount(5, 'meta.kinds');

    $this->get("/api/v1/supplier/products/{$p->id}/documents/{$id}/download", sellerAs($user))->assertOk()
        ->assertDownload('fsc-cert.pdf');

    $this->deleteJson("/api/v1/supplier/products/{$p->id}/documents/{$id}", [], sellerAs($user))->assertOk();
    expect($p->documents()->count())->toBe(0);
});

it('validates kind, file type, size and dates', function () {
    [$user, , $p] = parityCatalogue();
    $url = "/api/v1/supplier/products/{$p->id}/documents";
    $pdf = fn () => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf');
    $h = fn () => sellerAs($user);

    $this->postJson($url, [], $h())->assertStatus(422)->assertJsonStructure(['error' => ['code', 'details' => ['kind', 'file']]]);
    $this->post($url, ['kind' => 'passport', 'file' => $pdf()], $h())->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['kind']]]);
    $this->post($url, ['kind' => 'other', 'file' => UploadedFile::fake()->create('x.exe', 10, 'application/x-msdownload')], $h())
        ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['file']]]);
    $this->post($url, ['kind' => 'other', 'file' => UploadedFile::fake()->create('big.pdf', 10241, 'application/pdf')], $h())
        ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['file']]]);
    $this->post($url, ['kind' => 'other', 'file' => $pdf(), 'issued_at' => now()->subDay()->toDateString(), 'expires_at' => now()->subWeek()->toDateString()], $h())
        ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['expires_at']]]);

    expect($p->documents()->count())->toBe(0)->and(Storage::disk('documents')->allFiles())->toBe([]);
});

it('404s documents of another company product and 403s a read-only member writing', function () {
    [$owner, , $p] = parityCatalogue();
    $this->post("/api/v1/supplier/products/{$p->id}/documents", ['kind' => 'other', 'file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')], sellerAs($owner))->assertCreated();
    $docId = $p->documents()->firstOrFail()->id;

    [$outsider] = sellerParityOutsider();
    $this->getJson("/api/v1/supplier/products/{$p->id}/documents", sellerAs($outsider))->assertNotFound();
    $this->post("/api/v1/supplier/products/{$p->id}/documents", ['kind' => 'other', 'file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')], sellerAs($outsider))->assertNotFound();
    $this->get("/api/v1/supplier/products/{$p->id}/documents/{$docId}/download", sellerAs($outsider))->assertNotFound();
    $this->deleteJson("/api/v1/supplier/products/{$p->id}/documents/{$docId}", [], sellerAs($outsider))->assertNotFound();

    $member = User::factory()->create();
    $p->company->users()->attach($member, ['role' => 'member', 'is_primary' => false]);
    $this->post("/api/v1/supplier/products/{$p->id}/documents", ['kind' => 'other', 'file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')], sellerAs($member))->assertForbidden();
    $this->deleteJson("/api/v1/supplier/products/{$p->id}/documents/{$docId}", [], sellerAs($member))->assertForbidden();
    $this->getJson("/api/v1/supplier/products/{$p->id}/documents", sellerAs($member))->assertOk();
    expect($p->documents()->count())->toBe(1);
});

it('404s a document id that belongs to another product', function () {
    [$user, $company, $p] = parityCatalogue();
    $q = Product::factory()->for($company)->create();
    $this->post("/api/v1/supplier/products/{$q->id}/documents", ['kind' => 'other', 'file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')], sellerAs($user))->assertCreated();
    $docId = $q->documents()->firstOrFail()->id;

    $this->deleteJson("/api/v1/supplier/products/{$p->id}/documents/{$docId}", [], sellerAs($user))->assertNotFound();
    $this->get("/api/v1/supplier/products/{$p->id}/documents/{$docId}/download", sellerAs($user))->assertNotFound();
});

/* ------------------------------------------------------ BC9 company gallery */

it('requires a token and a company for the gallery', function () {
    $this->postJson('/api/v1/company/gallery')->assertUnauthorized();
    $this->deleteJson('/api/v1/company/gallery/1')->assertUnauthorized();

    $buyer = User::factory()->create();
    $this->postJson('/api/v1/company/gallery', [], sellerAs($buyer))->assertForbidden();
    $this->deleteJson('/api/v1/company/gallery/1', [], sellerAs($buyer))->assertForbidden();
});

it('adds a portfolio image, resized by GD, under an unguessable public name', function () {
    [$user, $company] = parityCatalogue();

    $res = $this->post('/api/v1/company/gallery', [
        'image' => UploadedFile::fake()->image('wardrobe.png', 3200, 1600),
        'caption' => 'Oak wardrobe',
        'is_portfolio' => '1',
        'completed_on' => now()->subWeek()->toDateString(),
        'materials_used' => 'Oak, brass',
    ], sellerAs($user))
        ->assertCreated()
        ->assertJsonPath('data.caption', 'Oak wardrobe')
        ->assertJsonPath('data.is_portfolio', true)
        ->assertJsonPath('data.materials_used', 'Oak, brass');

    $row = CompanyGallery::findOrFail($res->json('data.id'));
    expect($row->company_id)->toBe($company->id)
        ->and($row->image_path)->toMatch('#^companies/gallery/[A-Za-z0-9]{40}\.jpg$#');
    Storage::disk('public')->assertExists($row->image_path);

    [$w, $h] = getimagesizefromstring(Storage::disk('public')->get($row->image_path));
    expect(max($w, $h))->toBe(1600)->and($w)->toBe(1600)->and($h)->toBe(800);
    expect($company->gallery()->portfolio()->count())->toBe(1);
});

it('enforces the plan gallery limit with gallery_limit_reached', function () {
    [$user, $company] = parityCatalogue();
    $limit = $company->maxGalleryImages();
    foreach (range(1, $limit) as $i) {
        CompanyGallery::create(['company_id' => $company->id, 'image_path' => "companies/gallery/seed{$i}.jpg", 'sort_order' => $i]);
    }

    $this->post('/api/v1/company/gallery', ['image' => UploadedFile::fake()->image('a.jpg', 100, 100)], sellerAs($user))
        ->assertStatus(422)->assertJsonPath('error.code', 'gallery_limit_reached');

    expect($company->gallery()->count())->toBe($limit)->and(Storage::disk('public')->allFiles())->toBe([]);
});

it('validates the gallery payload', function () {
    [$user] = parityCatalogue();
    $h = fn () => sellerAs($user);

    $this->postJson('/api/v1/company/gallery', [], $h())->assertStatus(422)->assertJsonStructure(['error' => ['code', 'details' => ['image']]]);
    $this->post('/api/v1/company/gallery', ['image' => UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf')], $h())
        ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['image']]]);
    $this->post('/api/v1/company/gallery', ['image' => UploadedFile::fake()->image('a.jpg')->size(6000)], $h())
        ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['image']]]);
    $this->post('/api/v1/company/gallery', [
        'image' => UploadedFile::fake()->image('a.jpg', 50, 50),
        'completed_on' => now()->addYear()->toDateString(),
        'caption' => str_repeat('a', 256),
    ], $h())->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['completed_on', 'caption']]]);
});

it('deletes only the own company gallery image and removes the file', function () {
    [$user, $company] = parityCatalogue();
    Storage::disk('public')->put('companies/gallery/mine.jpg', 'x');
    $mine = CompanyGallery::create(['company_id' => $company->id, 'image_path' => 'companies/gallery/mine.jpg']);

    [$outsider, $otherCompany] = sellerParityOutsider();
    Storage::disk('public')->put('companies/gallery/theirs.jpg', 'x');
    $theirs = CompanyGallery::create(['company_id' => $otherCompany->id, 'image_path' => 'companies/gallery/theirs.jpg']);

    $this->deleteJson("/api/v1/company/gallery/{$theirs->id}", [], sellerAs($user))->assertNotFound();
    $this->deleteJson("/api/v1/company/gallery/{$mine->id}", [], sellerAs($outsider))->assertNotFound();
    expect(CompanyGallery::count())->toBe(2);

    $this->deleteJson("/api/v1/company/gallery/{$mine->id}", [], sellerAs($user))->assertOk();
    expect(CompanyGallery::whereKey($mine->id)->exists())->toBeFalse();
    Storage::disk('public')->assertMissing('companies/gallery/mine.jpg');
    Storage::disk('public')->assertExists('companies/gallery/theirs.jpg');
});

/* -------------------------------------------- BC12 publish / unpublish toggle */

function publishableProduct(string $role = 'owner', ProductStatus $status = ProductStatus::Draft, array $extra = []): array
{
    $species = Species::factory()->create();

    return parityCatalogue($role, [
        'status' => $status->value,
        'species_id' => $species->id,
        'description' => 'A sufficiently long description of this sawn timber product.',
        'primary_image_path' => 'products/main.jpg',
        ...$extra,
    ]);
}

it('requires a token for the product status toggle', function () {
    [, , $p] = publishableProduct();

    $this->patchJson("/api/v1/supplier/products/{$p->id}", ['status' => 'active'])->assertUnauthorized();
});

it('publishes a draft and unpublishes it again via PATCH status', function () {
    [$user, , $p] = publishableProduct();

    $this->patchJson("/api/v1/supplier/products/{$p->id}", ['status' => 'active'], sellerAs($user))
        ->assertOk()->assertJsonPath('data.status', 'active');
    expect($p->refresh()->status)->toBe(ProductStatus::Active);

    $this->patchJson("/api/v1/supplier/products/{$p->id}", ['status' => 'draft'], sellerAs($user))
        ->assertOk()->assertJsonPath('data.status', 'draft');
    expect($p->refresh()->status)->toBe(ProductStatus::Draft);
});

it('422s publishing an incomplete listing with the missing fields', function () {
    [$user, , $p] = publishableProduct('owner', ProductStatus::Draft, ['primary_image_path' => null, 'description' => 'short']);

    $this->patchJson("/api/v1/supplier/products/{$p->id}", ['status' => 'active'], sellerAs($user))
        ->assertStatus(422)
        ->assertJsonStructure(['error' => ['code', 'details' => ['primary_image_path', 'description']]]);

    expect($p->refresh()->status)->toBe(ProductStatus::Draft);
});

it('409s publishing when the company is suspended (company_cannot_publish)', function () {
    [$user, $company, $p] = publishableProduct();
    $company->forceFill(['status' => CompanyStatus::Suspended])->save();

    $this->patchJson("/api/v1/supplier/products/{$p->id}", ['status' => 'active'], sellerAs($user))
        ->assertStatus(409)->assertJsonPath('error.code', 'company_cannot_publish');

    expect($p->refresh()->status)->toBe(ProductStatus::Draft);
});

it('rejects an invalid status value', function () {
    [$user, , $p] = publishableProduct();

    $this->patchJson("/api/v1/supplier/products/{$p->id}", ['status' => 'banana'], sellerAs($user))
        ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['status']]]);
});

it('403s a read-only member and 404s another company product on the toggle', function () {
    [$member, , $p] = publishableProduct('member');
    $this->patchJson("/api/v1/supplier/products/{$p->id}", ['status' => 'active'], sellerAs($member))->assertForbidden();

    // An owner of a different company: the foreign product is a 404.
    [$otherOwner] = publishableProduct();
    $this->patchJson("/api/v1/supplier/products/{$p->id}", ['status' => 'active'], sellerAs($otherOwner))->assertNotFound();
    expect($p->refresh()->status)->toBe(ProductStatus::Draft);
});

it('refuses publishing an archived product', function () {
    [$user, , $p] = publishableProduct('owner', ProductStatus::Archived);

    $this->patchJson("/api/v1/supplier/products/{$p->id}", ['status' => 'active'], sellerAs($user))
        ->assertStatus(409)->assertJsonPath('error.code', 'product_archived');
});

it('accepts the legality and certificate kind aliases and stores canonical kinds', function (string $alias, string $canonical) {
    [$user, , $p] = parityCatalogue();

    $this->post("/api/v1/supplier/products/{$p->id}/documents", [
        'kind' => $alias,
        'file' => UploadedFile::fake()->create('doc.pdf', 100, 'application/pdf'),
    ], sellerAs($user))->assertCreated()->assertJsonPath('data.kind', $canonical);

    expect($p->documents()->latest('id')->first()->type)->toBe($canonical);
})->with([['legality', 'legal_origin'], ['certificate', 'fsc_pefc'], ['other', 'other']]);

it('still rejects an unknown product document kind', function () {
    [$user, , $p] = parityCatalogue();

    $this->post("/api/v1/supplier/products/{$p->id}/documents", [
        'kind' => 'banana',
        'file' => UploadedFile::fake()->create('doc.pdf', 100, 'application/pdf'),
    ], sellerAs($user))->assertStatus(422);
});

it('lists only the caller company gallery in position order with the contract keys', function () {
    [$user, $company] = parityCatalogue();
    [, $other] = parityCatalogue();
    CompanyGallery::create(['company_id' => $company->id, 'image_path' => 'companies/gallery/b.jpg', 'sort_order' => 2, 'caption' => 'Second', 'is_portfolio' => true, 'materials_used' => 'Oak']);
    CompanyGallery::create(['company_id' => $company->id, 'image_path' => 'companies/gallery/a.jpg', 'sort_order' => 1, 'caption' => 'First']);
    CompanyGallery::create(['company_id' => $other->id, 'image_path' => 'companies/gallery/x.jpg', 'sort_order' => 1, 'caption' => 'Foreign']);

    $res = $this->getJson('/api/v1/company/gallery', sellerAs($user))->assertOk()->assertJsonCount(2, 'data');

    expect(collect($res->json('data'))->pluck('caption')->all())->toBe(['First', 'Second'])
        ->and($res->json('data.1'))->toHaveKeys(['id', 'url', 'caption', 'is_portfolio', 'completed_on', 'materials_used', 'position', 'created_at'])
        ->and($res->json('data.1.is_portfolio'))->toBeTrue();

    $this->getJson('/api/v1/company/gallery', sellerAs(User::factory()->create()))->assertForbidden();
});

it('requires a token to list the gallery', function () {
    $this->getJson('/api/v1/company/gallery')->assertUnauthorized();
});
<?php

use App\Models\Company;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Storage::fake('public');
});

function galleryUser(): array
{
    $user = User::factory()->create();
    $company = Company::factory()->publiclyVisible()->create();
    $company->users()->attach($user, ['role' => 'owner']);

    return [$user, $company];
}

function uploadPhoto($test, User $user, Product $product, array $extra = [])
{
    return $test->actingAs($user, 'sanctum')->postJson(
        "/api/v1/supplier/products/{$product->id}/images",
        ['image' => UploadedFile::fake()->image('p.jpg')] + $extra,
    );
}

it('keeps the first photo when a second is uploaded and the first stays primary', function () {
    [$user, $company] = galleryUser();
    $product = Product::factory()->for($company)->create(['primary_image_path' => null]);

    uploadPhoto($this, $user, $product)->assertCreated();
    $firstPath = $product->fresh()->primary_image_path;
    $second = uploadPhoto($this, $user, $product)->assertCreated();

    $product->refresh();
    expect($product->primary_image_path)->toBe($firstPath)
        ->and($product->images()->count())->toBe(2);
    Storage::disk('public')->assertExists($firstPath);

    $images = $second->json('data.images');
    expect($images)->toHaveCount(2)
        ->and($images[0])->toHaveKeys(['id', 'url', 'is_primary', 'position', 'alt'])
        ->and($images[0]['is_primary'])->toBeTrue()
        ->and($images[1]['is_primary'])->toBeFalse()
        ->and($images[0]['url'])->toStartWith('http')
        ->and($images[1]['position'])->toBeGreaterThan($images[0]['position']);
});

it('keeps an existing legacy primary image when uploading another', function () {
    [$user, $company] = galleryUser();
    Storage::disk('public')->put('products/legacy.jpg', 'x');
    $product = Product::factory()->for($company)->create(['primary_image_path' => 'products/legacy.jpg']);

    $res = uploadPhoto($this, $user, $product)->assertCreated();

    expect($product->fresh()->primary_image_path)->toBe('products/legacy.jpg');
    expect($res->json('data.images'))->toHaveCount(2);
    Storage::disk('public')->assertExists('products/legacy.jpg');
});

it('enforces the plan gallery limit with gallery_limit_reached', function () {
    [$user, $company] = galleryUser();
    $product = Product::factory()->for($company)->create(['primary_image_path' => null]);
    $limit = $company->maxGalleryImages();

    for ($i = 0; $i < $limit; $i++) {
        uploadPhoto($this, $user, $product)->assertCreated();
    }

    $res = uploadPhoto($this, $user, $product)->assertStatus(422);
    expect($res->json('error.code'))->toBe('gallery_limit_reached')
        ->and($res->json('error.message'))->toBeString()
        ->and($product->images()->count())->toBe($limit);
});

it('promotes the next photo when the primary is deleted and removes the file', function () {
    [$user, $company] = galleryUser();
    $product = Product::factory()->for($company)->create(['primary_image_path' => null]);
    uploadPhoto($this, $user, $product);
    uploadPhoto($this, $user, $product);
    $rows = $product->images()->get();
    [$a, $b] = [$rows[0], $rows[1]];

    $res = $this->actingAs($user, 'sanctum')
        ->deleteJson("/api/v1/supplier/products/{$product->id}/images/{$a->id}")->assertOk();

    expect($product->fresh()->primary_image_path)->toBe($b->path)
        ->and($b->fresh()->is_primary)->toBeTrue()
        ->and($res->json('data.images'))->toHaveCount(1)
        ->and($res->json('data.images.0.is_primary'))->toBeTrue();
    Storage::disk('public')->assertMissing($a->path);

    $this->actingAs($user, 'sanctum')
        ->deleteJson("/api/v1/supplier/products/{$product->id}/images/{$b->id}")->assertOk();
    expect($product->fresh()->primary_image_path)->toBeNull();
});

it('sets a chosen photo as primary', function () {
    [$user, $company] = galleryUser();
    $product = Product::factory()->for($company)->create(['primary_image_path' => null]);
    uploadPhoto($this, $user, $product);
    uploadPhoto($this, $user, $product);
    $b = $product->images()->get()[1];

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/v1/supplier/products/{$product->id}/images/{$b->id}/primary")
        ->assertOk()->assertJsonPath('data.images.1.is_primary', true);

    expect($product->fresh()->primary_image_path)->toBe($b->path)
        ->and($product->images()->where('is_primary', true)->count())->toBe(1);
});

it('reorders photos via the reorder route', function () {
    [$user, $company] = galleryUser();
    $product = Product::factory()->for($company)->create(['primary_image_path' => null]);
    uploadPhoto($this, $user, $product);
    uploadPhoto($this, $user, $product);
    [$a, $b] = [$product->images()->get()[0], $product->images()->get()[1]];

    $this->actingAs($user, 'sanctum')
        ->patchJson("/api/v1/supplier/products/{$product->id}/images/reorder", ['ids' => [$b->id, $a->id]])
        ->assertOk();

    expect($b->fresh()->sort_order)->toBe(1)->and($a->fresh()->sort_order)->toBe(2);
});

it('404s every gallery action on another company product', function () {
    [$user] = galleryUser();
    $other = Product::factory()->create();
    $row = $other->images()->create(['path' => 'products/x.jpg', 'sort_order' => 1]);

    uploadPhoto($this, $user, $other)->assertNotFound();
    $this->actingAs($user, 'sanctum')->deleteJson("/api/v1/supplier/products/{$other->id}/images/{$row->id}")->assertNotFound();
    $this->actingAs($user, 'sanctum')->postJson("/api/v1/supplier/products/{$other->id}/images/{$row->id}/primary")->assertNotFound();
    $this->actingAs($user, 'sanctum')->patchJson("/api/v1/supplier/products/{$other->id}/images/reorder", ['ids' => [$row->id]])->assertNotFound();
});

it('404s a foreign image id on an owned product', function () {
    [$user, $company] = galleryUser();
    $product = Product::factory()->for($company)->create();
    $foreign = Product::factory()->create()->images()->create(['path' => 'products/x.jpg', 'sort_order' => 1]);

    $this->actingAs($user, 'sanctum')->postJson("/api/v1/supplier/products/{$product->id}/images/{$foreign->id}/primary")->assertNotFound();
});

it('returns validation errors in the error envelope', function () {
    [$user, $company] = galleryUser();
    $product = Product::factory()->for($company)->create();

    $res = $this->actingAs($user, 'sanctum')
        ->postJson("/api/v1/supplier/products/{$product->id}/images", [
            'image' => UploadedFile::fake()->create('doc.pdf', 100, 'application/pdf'),
        ])->assertStatus(422);
    expect($res->json('error.code'))->toBe('validation_failed')
        ->and($res->json('error.details'))->toHaveKey('image');

    $res = $this->actingAs($user, 'sanctum')
        ->postJson("/api/v1/supplier/products/{$product->id}/images", [])->assertStatus(422);
    expect($res->json('error.details'))->toHaveKey('image');
});

it('backfills legacy primary images idempotently in the migration', function () {
    $product = Product::factory()->create(['primary_image_path' => 'products/old.jpg']);
    $migration = require database_path('migrations/2026_10_06_100000_add_is_primary_to_product_images_table.php');

    $migration->up();
    $migration->up();

    expect($product->images()->count())->toBe(1)
        ->and($product->images()->first()->is_primary)->toBeTrue();
});

it('loads gallery rows for the whole supplier product list in one query', function () {
    [$user, $company] = galleryUser();
    foreach (range(1, 2) as $_) {
        $p = Product::factory()->for($company)->create();
        $p->images()->create(['path' => 'products/a.jpg', 'sort_order' => 1]);
        $p->images()->create(['path' => 'products/b.jpg', 'sort_order' => 2]);
    }
    $count = function () use ($user) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/supplier/products')->assertOk();

        return collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'product_images'))->count();
    };
    $small = $count();

    foreach (range(1, 6) as $_) {
        $p = Product::factory()->for($company)->create();
        $p->images()->create(['path' => 'products/a.jpg', 'sort_order' => 1]);
    }

    expect($small)->toBe(1)->and($count())->toBe(1);
});

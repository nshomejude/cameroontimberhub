<?php

use App\Enums\ProductStatus;
use App\Models\Company;
use App\Models\Product;
use App\Models\TimberLot;
use App\Models\User;
use App\Support\GeoJsonPolygon;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;

function squareAround(float $lng, float $lat, float $d = 0.01): array
{
    return ['type' => 'Polygon', 'coordinates' => [[
        [$lng - $d, $lat - $d], [$lng + $d, $lat - $d], [$lng + $d, $lat + $d], [$lng - $d, $lat + $d], [$lng - $d, $lat - $d],
    ]]];
}

function exactLot(Company $company): TimberLot
{
    return TimberLot::factory()->available()->for($company)->create([
        'origin_latitude' => 4.123456,
        'origin_longitude' => 9.987654,
        'origin_boundary' => squareAround(9.987654, 4.123456),
    ]);
}

// ---- Privacy -------------------------------------------------------------

it('anonymous API passport returns coarse coordinates and no polygon', function () {
    $lot = exactLot(Company::factory()->publiclyVisible()->create());

    $res = $this->getJson("/api/v1/lots/{$lot->lot_number}/passport")->assertOk();

    expect($res->json('data.origin_latitude'))->toBe(4.1)
        ->and($res->json('data.origin_longitude'))->toEqual(10)
        ->and($res->json('data.origin_boundary'))->toBeNull()
        ->and($res->json('data.origin_boundary_recorded'))->toBeTrue()
        ->and($res->json('data.origin_boundary_point_count'))->toBe(4);
    expect($res->getContent())->not->toContain('4.123456')->not->toContain('9.987654')->not->toContain('Polygon');
});

it('owner company members see exact coordinates and polygon on the API passport', function () {
    $company = Company::factory()->publiclyVisible()->create();
    $lot = exactLot($company);
    $user = User::factory()->create();
    $company->users()->attach($user, ['role' => 'owner']);
    $this->withToken($user->createToken("t")->plainTextToken);

    $res = $this->getJson("/api/v1/lots/{$lot->lot_number}/passport")->assertOk();

    expect($res->json('data.origin_latitude'))->toBe(4.123456)
        ->and($res->json('data.origin_boundary.type'))->toBe('Polygon');
});

it('staff with compliance.export see exact data; other users do not', function () {
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    \Spatie\Permission\Models\Permission::findOrCreate('compliance.export', 'web');
    $lot = exactLot(Company::factory()->publiclyVisible()->create());

    $staff = User::factory()->create();
    $staff->givePermissionTo('compliance.export');
    $this->withToken($staff->createToken("t")->plainTextToken);
    $this->getJson("/api/v1/lots/{$lot->lot_number}/passport")->assertJsonPath('data.origin_latitude', 4.123456);
});

it('authenticated users who are neither owner nor compliance staff get coarse data', function () {
    $lot = exactLot(Company::factory()->publiclyVisible()->create());
    $this->withToken(User::factory()->create()->createToken("t")->plainTextToken);
    $this->getJson("/api/v1/lots/{$lot->lot_number}/passport")
        ->assertJsonPath('data.origin_latitude', 4.1)
        ->assertJsonPath('data.origin_boundary', null);
});

it('public product traceability harvest_location is coarse', function () {
    $company = Company::factory()->publiclyVisible()->create();
    $product = Product::factory()->create([
        'company_id' => $company->getKey(), 'status' => ProductStatus::Active, 'moq_quantity' => null,
    ]);
    TimberLot::factory()->available()->create([
        'company_id' => $company->getKey(), 'product_id' => $product->getKey(),
        'origin_latitude' => 4.123456, 'origin_longitude' => 9.987654,
        'origin_boundary' => squareAround(9.987654, 4.123456),
    ]);

    $res = $this->getJson("/api/v1/products/{$product->slug}")->assertOk();

    expect($res->json('data.traceability.harvest_location.latitude'))->toBe(4.1)
        ->and($res->json('data.traceability.harvest_location.longitude'))->toEqual(10);
    expect($res->getContent())->not->toContain('4.123456')->not->toContain('Polygon');
});

// ---- Validation ----------------------------------------------------------

function originFails(array $attrs, string $field, ?string $contains = null): void
{
    try {
        TimberLot::factory()->for(Company::factory()->create())->create($attrs);
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey($field);
        if ($contains) {
            expect(implode(' ', $e->errors()[$field]))->toContain($contains);
        }

        return;
    }
    throw new RuntimeException('Expected ValidationException for '.$field);
}

it('validates latitude range', function () {
    originFails(['origin_country' => 'GA', 'origin_latitude' => 91, 'origin_longitude' => 10], 'origin_latitude', '-90 and 90');
    expect(TimberLot::factory()->for(Company::factory()->create())->create(['origin_country' => 'GA', 'origin_latitude' => -0.8, 'origin_longitude' => 11.6]))->toBeInstanceOf(TimberLot::class);
});

it('validates longitude range', function () {
    originFails(['origin_country' => 'GA', 'origin_latitude' => 1, 'origin_longitude' => 181], 'origin_longitude', '-180 and 180');
    expect(TimberLot::factory()->for(Company::factory()->create())->create(['origin_country' => 'GA', 'origin_latitude' => 1, 'origin_longitude' => 179.5]))->toBeInstanceOf(TimberLot::class);
});

it('requires CM points inside the Cameroon bounding box', function () {
    originFails(['origin_country' => 'CM', 'origin_latitude' => 48.85, 'origin_longitude' => 2.35], 'origin_latitude', 'outside Cameroon');
    expect(TimberLot::factory()->for(Company::factory()->create())->create(['origin_country' => 'CM', 'origin_latitude' => 4.05, 'origin_longitude' => 9.7]))->toBeInstanceOf(TimberLot::class);
});

it('rejects boundary vertices out of range', function () {
    $lot = TimberLot::factory()->for(Company::factory()->create())->make();
    expect(fn () => $lot->origin_boundary = ['type' => 'Polygon', 'coordinates' => [[[9, 4], [200, 4], [9, 5], [9, 4]]]])
        ->toThrow(InvalidArgumentException::class, 'out of range');
});

it('rejects unclosed or too-short rings, accepts closed ones', function () {
    $lot = TimberLot::factory()->for(Company::factory()->create())->make();
    expect(fn () => $lot->origin_boundary = ['type' => 'Polygon', 'coordinates' => [[[9, 4], [9.1, 4], [9, 4.1]]]])
        ->toThrow(InvalidArgumentException::class);
    expect(fn () => $lot->origin_boundary = ['type' => 'Polygon', 'coordinates' => [[[9, 4], [9.1, 4], [9.1, 4.1], [9, 4.2]]]])
        ->toThrow(InvalidArgumentException::class);
    $lot->origin_boundary = squareAround(9.7, 4.05);
    expect($lot->origin_boundary['type'])->toBe('Polygon');
});

it('rejects self-intersecting (bow-tie) polygons, accepts simple ones', function () {
    $bowtie = ['type' => 'Polygon', 'coordinates' => [[[9, 4], [9.1, 4.1], [9.1, 4], [9, 4.1], [9, 4]]]];
    expect(GeoJsonPolygon::isValid($bowtie))->toBeFalse()
        ->and(GeoJsonPolygon::geometryErrors($bowtie)[0])->toContain('self-intersecting')
        ->and(GeoJsonPolygon::isValid(squareAround(9.7, 4.05)))->toBeTrue();

    $lot = TimberLot::factory()->for(Company::factory()->create())->make();
    expect(fn () => $lot->origin_boundary = $bowtie)->toThrow(InvalidArgumentException::class);
});

it('requires the point inside or near the polygon', function () {
    originFails([
        'origin_latitude' => 4.05, 'origin_longitude' => 9.7,
        'origin_boundary' => squareAround(10.5, 5.0),
    ], 'origin_boundary', 'inside');

    $ok = TimberLot::factory()->for(Company::factory()->create())->create([
        'origin_latitude' => 4.05, 'origin_longitude' => 9.7, 'origin_boundary' => squareAround(9.7, 4.05),
    ]);
    $near = TimberLot::factory()->for(Company::factory()->create())->create([
        'origin_latitude' => 4.05, 'origin_longitude' => 9.7 + 0.0105, 'origin_boundary' => squareAround(9.7, 4.05),
    ]);
    expect($ok->exists && $near->exists)->toBeTrue();
});

it('validates on update too', function () {
    $lot = TimberLot::factory()->for(Company::factory()->create())->create();
    expect(fn () => $lot->update(['origin_latitude' => 95, 'origin_longitude' => 10]))->toThrow(ValidationException::class);
});

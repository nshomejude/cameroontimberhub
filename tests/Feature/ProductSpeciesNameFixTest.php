<?php

use App\Models\Company;
use App\Models\Product;
use App\Models\Species;
use App\Models\TimberLot;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function speciesFixMigration(): object
{
    return require base_path('database/migrations/2026_10_06_120000_fix_product_species_name_contradictions.php');
}

function speciesFixFixture(): array
{
    $company = Company::factory()->publiclyVisible()->create();
    $sapele = Species::factory()->create(['common_name' => 'Sapele', 'trade_names' => ['Aboudikro']]);
    $ayous = Species::factory()->create(['common_name' => 'Ayous', 'trade_names' => ['Obeche']]);
    $iroko = Species::factory()->create(['common_name' => 'Iroko', 'french_name' => 'Iroko']);

    $wrong = Product::factory()->active()->for($company)->for($ayous)->create(['name' => 'Sapele Board 25mm']);
    $ok = Product::factory()->active()->for($company)->for($iroko)->create(['name' => 'Iroko Beam 50x150']);
    $neutral = Product::factory()->active()->for($company)->for($ayous)->create(['name' => 'Sawn boards']);
    $both = Product::factory()->active()->for($company)->for($ayous)->create(['name' => 'Ayous and Sapele mix']);
    $ambiguous = Product::factory()->active()->for($company)->for($ayous)->create(['name' => 'Sapele or Iroko planks']);
    $trade = Product::factory()->active()->for($company)->for($iroko)->create(['name' => 'Aboudikro decking']);

    return compact('company', 'sapele', 'ayous', 'iroko', 'wrong', 'ok', 'neutral', 'both', 'ambiguous', 'trade');
}

function speciesFixLot(array $f, string $species): TimberLot
{
    // ProductObserver may already have auto-created the lot for an active product with a MOQ.
    $lot = TimberLot::query()->where('product_id', $f['wrong']->id)->first()
        ?? TimberLot::factory()->create(['product_id' => $f['wrong']->id, 'company_id' => $f['company']->id]);
    $lot->update(['species_id' => $f[$species]->id]);

    return $lot;
}

it('repoints only unambiguous contradictions, logs them, and skips ambiguous ones', function () {
    $f = speciesFixFixture();
    $lot = speciesFixLot($f, 'ayous');

    speciesFixMigration()->up();

    expect($f['wrong']->fresh()->species_id)->toBe($f['sapele']->id)
        ->and($f['trade']->fresh()->species_id)->toBe($f['sapele']->id)
        ->and($lot->fresh()->species_id)->toBe($f['sapele']->id)
        ->and($f['ok']->fresh()->species_id)->toBe($f['iroko']->id)
        ->and($f['neutral']->fresh()->species_id)->toBe($f['ayous']->id)
        ->and($f['both']->fresh()->species_id)->toBe($f['ayous']->id)
        ->and($f['ambiguous']->fresh()->species_id)->toBe($f['ayous']->id);

    $log = DB::table('product_species_corrections')->get();
    expect($log->where('action', 'changed')->pluck('product_id')->sort()->values()->all())
        ->toBe(collect([$f['wrong']->id, $f['trade']->id])->sort()->values()->all())
        ->and($log->where('action', 'skipped')->pluck('product_id')->all())->toBe([$f['ambiguous']->id]);

    $row = $log->firstWhere('product_id', $f['wrong']->id);
    expect($row->old_species_id)->toBe($f['ayous']->id)->and($row->new_species_id)->toBe($f['sapele']->id)
        ->and((bool) $row->lot_changed)->toBeTrue();
});

it('leaves a lot alone when its species differs from the product old species', function () {
    $f = speciesFixFixture();
    $lot = speciesFixLot($f, 'iroko');

    speciesFixMigration()->up();

    expect($lot->fresh()->species_id)->toBe($f['iroko']->id);
});

it('is idempotent', function () {
    $f = speciesFixFixture();

    speciesFixMigration()->up();
    $count = DB::table('product_species_corrections')->count();
    speciesFixMigration()->up();

    expect(DB::table('product_species_corrections')->count())->toBe($count)
        ->and($f['wrong']->fresh()->species_id)->toBe($f['sapele']->id);
});

it('reverts from the log on down()', function () {
    $f = speciesFixFixture();
    $lot = speciesFixLot($f, 'ayous');

    $migration = speciesFixMigration();
    $migration->up();
    $migration->down();

    expect($f['wrong']->fresh()->species_id)->toBe($f['ayous']->id)
        ->and($f['trade']->fresh()->species_id)->toBe($f['iroko']->id)
        ->and($lot->fresh()->species_id)->toBe($f['ayous']->id)
        ->and(Schema::hasTable('product_species_corrections'))->toBeFalse();
});

it('audit command is a read-only dry run', function () {
    $f = speciesFixFixture();

    $this->artisan('products:audit-species-names')
        ->expectsOutputToContain('Sapele Board 25mm')
        ->expectsOutputToContain('2 would be changed, 1 skipped. Nothing was written.')
        ->assertSuccessful();

    expect($f['wrong']->fresh()->species_id)->toBe($f['ayous']->id)
        ->and(DB::table('product_species_corrections')->count())->toBe(0);
});

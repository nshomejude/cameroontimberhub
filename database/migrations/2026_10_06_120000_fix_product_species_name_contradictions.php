<?php

declare(strict_types=1);

use App\Services\ProductSpeciesAudit;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DATA migration: repoints products whose name unambiguously names a different
 * species than their species_id (e.g. "Sapele board 25mm" -> Ayous).
 *
 * Every decision is logged in `product_species_corrections` (action `changed`
 * with old/new species + the linked timber lot, or `skipped` with the reason)
 * so it is auditable; down() reverses exactly the logged changes.
 *
 * Idempotent: once a product is fixed it no longer contradicts, and skipped
 * cases are logged at most once per product.
 *
 * The linked timber lot (created by ProductObserver, which copies species from
 * the product) is only touched when its species still equals the product's OLD
 * species — i.e. it is clearly the auto-copied value.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('product_species_corrections')) {
            Schema::create('product_species_corrections', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('product_id')->index();
                $table->string('action', 20); // changed | skipped
                $table->unsignedBigInteger('old_species_id')->nullable();
                $table->unsignedBigInteger('new_species_id')->nullable();
                $table->unsignedBigInteger('timber_lot_id')->nullable();
                $table->boolean('lot_changed')->default(false);
                $table->string('product_name')->nullable();
                $table->text('reason')->nullable();
                $table->timestampTz('reverted_at')->nullable();
                $table->timestampsTz();
            });
        }

        DB::transaction(function () {
            foreach (app(ProductSpeciesAudit::class)->contradictions() as $row) {
                if ($row['action'] === 'skip') {
                    $exists = DB::table('product_species_corrections')
                        ->where('product_id', $row['product_id'])->where('action', 'skipped')->exists();

                    if (! $exists) {
                        DB::table('product_species_corrections')->insert([
                            'product_id' => $row['product_id'],
                            'action' => 'skipped',
                            'old_species_id' => $row['current_species_id'],
                            'product_name' => $row['product_name'],
                            'reason' => $row['reason'].': '.implode(', ', array_column($row['matched'], 'name')),
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }

                    continue;
                }

                $lot = DB::table('timber_lots')->where('product_id', $row['product_id'])->first(['id', 'species_id']);
                $lotChanged = $lot !== null && (int) $lot->species_id === $row['current_species_id'];

                DB::table('products')->where('id', $row['product_id'])->update([
                    'species_id' => $row['new_species_id'],
                    'updated_at' => now(),
                ]);

                if ($lotChanged) {
                    DB::table('timber_lots')->where('id', $lot->id)->update([
                        'species_id' => $row['new_species_id'],
                        'updated_at' => now(),
                    ]);
                }

                DB::table('product_species_corrections')->insert([
                    'product_id' => $row['product_id'],
                    'action' => 'changed',
                    'old_species_id' => $row['current_species_id'],
                    'new_species_id' => $row['new_species_id'],
                    'timber_lot_id' => $lot?->id,
                    'lot_changed' => $lotChanged,
                    'product_name' => $row['product_name'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('product_species_corrections')) {
            return;
        }

        DB::transaction(function () {
            DB::table('product_species_corrections')->where('action', 'changed')->whereNull('reverted_at')->orderByDesc('id')->get()
                ->each(function ($log) {
                    // Only revert if nobody has changed the species again since.
                    DB::table('products')->where('id', $log->product_id)->where('species_id', $log->new_species_id)
                        ->update(['species_id' => $log->old_species_id, 'updated_at' => now()]);

                    if ($log->lot_changed && $log->timber_lot_id) {
                        DB::table('timber_lots')->where('id', $log->timber_lot_id)->where('species_id', $log->new_species_id)
                            ->update(['species_id' => $log->old_species_id, 'updated_at' => now()]);
                    }
                });
        });

        Schema::dropIfExists('product_species_corrections');
    }
};

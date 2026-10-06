<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Turns `product_images` into the full photo gallery: adds `is_primary` and
 * backfills every product's legacy `primary_image_path` into a row so the
 * mobile API can manage all photos uniformly. `products.primary_image_path`
 * stays and is kept equal to the primary row. The backfill is idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('product_images', 'is_primary')) {
            Schema::table('product_images', function (Blueprint $table) {
                $table->boolean('is_primary')->default(false)->after('alt');
            });
        }

        DB::table('products')
            ->whereNotNull('primary_image_path')
            ->where('primary_image_path', '!=', '')
            ->orderBy('id')
            ->select(['id', 'primary_image_path', 'name'])
            ->chunkById(500, function ($products) {
                foreach ($products as $product) {
                    $existing = DB::table('product_images')
                        ->where('product_id', $product->id)
                        ->where('path', $product->primary_image_path)
                        ->orderBy('id')
                        ->first();

                    if ($existing !== null) {
                        DB::table('product_images')->where('id', $existing->id)->update(['is_primary' => true]);

                        continue;
                    }

                    $min = DB::table('product_images')->where('product_id', $product->id)->min('sort_order');

                    DB::table('product_images')->insert([
                        'product_id' => $product->id,
                        'path' => $product->primary_image_path,
                        'alt' => $product->name,
                        'sort_order' => $min === null ? 0 : min(0, (int) $min - 1),
                        'is_primary' => true,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            });
    }

    public function down(): void
    {
        if (Schema::hasColumn('product_images', 'is_primary')) {
            Schema::table('product_images', function (Blueprint $table) {
                $table->dropColumn('is_primary');
            });
        }
    }
};

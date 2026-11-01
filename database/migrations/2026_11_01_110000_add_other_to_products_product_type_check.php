<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Allow ProductType::Other ("form on request") on products. */
return new class extends Migration
{
    private const TYPES = [
        'sawn_timber', 'logs', 'veneer', 'flooring', 'decking', 'mouldings', 'plywood', 'beams',
        'planks', 'boules', 'squares', 'sleepers', 'poles', 'slabs', 'laminated_panels', 'charcoal',
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        $this->replaceConstraint([...self::TYPES, 'other']);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        $this->replaceConstraint(self::TYPES);
    }

    /** @param  list<string>  $types */
    private function replaceConstraint(array $types): void
    {
        $list = collect($types)->map(fn (string $t): string => "'".$t."'")->implode(',');

        DB::statement('ALTER TABLE products DROP CONSTRAINT IF EXISTS products_type_check');
        DB::statement("ALTER TABLE products ADD CONSTRAINT products_type_check CHECK (product_type IN ({$list}))");
    }
};

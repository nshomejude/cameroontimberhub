<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Remove three unsourced marketing claims from the published About page's
 * "Why Cameroon?" list (forest-cover figure, trade-agreement/export-incentive
 * claim, national-commitment claim). Matches the exact seeded strings only, so
 * an admin-edited list is left alone. PageSeeder no longer contains them.
 */
return new class extends Migration
{
    private const REMOVE = [
        'Over 22 million hectares of forest cover',
        'Favourable trade agreements and export incentives',
        'A national commitment to legality and traceability',
    ];

    public function up(): void
    {
        $row = DB::table('pages')->where('slug', 'about')->first();

        if ($row === null || $row->data === null) {
            return;
        }

        $data = json_decode($row->data, true);
        $points = $data['why_points'] ?? null;

        if (! is_array($points)) {
            return;
        }

        $kept = array_values(array_filter($points, fn ($p) => ! (is_string($p) && in_array($p, self::REMOVE, true))));

        if (count($kept) === count($points)) {
            return;
        }

        $data['why_points'] = $kept;

        DB::table('pages')->where('slug', 'about')->update([
            'data' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
    }

    public function down(): void
    {
        // Intentionally irreversible: the removed claims were unsourced.
    }
};
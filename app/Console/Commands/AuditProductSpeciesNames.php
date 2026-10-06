<?php

namespace App\Console\Commands;

use App\Services\ProductSpeciesAudit;
use Illuminate\Console\Command;

/** Read-only (dry-run) report of products whose name contradicts their species_id. */
class AuditProductSpeciesNames extends Command
{
    protected $signature = 'products:audit-species-names';

    protected $description = 'Dry run: list products whose name mentions a different species than species_id (never writes).';

    public function handle(ProductSpeciesAudit $audit): int
    {
        $rows = $audit->contradictions();

        if ($rows === []) {
            $this->info('No product name / species contradictions found.');

            return self::SUCCESS;
        }

        $this->table(
            ['Product', 'Name', 'Current species', 'Would become', 'Action'],
            array_map(fn (array $r) => [
                $r['product_id'],
                $r['product_name'],
                "#{$r['current_species_id']} {$r['current_species']}",
                $r['action'] === 'fix' ? "#{$r['new_species_id']} {$r['new_species']}" : implode(' / ', array_column($r['matched'], 'name')),
                $r['action'] === 'fix' ? 'FIX' : 'SKIP (ambiguous)',
            ], $rows),
        );

        $fix = count(array_filter($rows, fn ($r) => $r['action'] === 'fix'));
        $this->line("{$fix} would be changed, ".(count($rows) - $fix).' skipped. Nothing was written.');

        return self::SUCCESS;
    }
}

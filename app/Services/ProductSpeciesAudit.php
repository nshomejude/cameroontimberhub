<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Finds products whose NAME names a species (common/French name or trade name)
 * different from the species their `species_id` points at.
 *
 * Deliberately conservative, read-only detection:
 *  - only products with a non-null species_id are considered;
 *  - a name only "matches" a species on a whole-word / whole-phrase basis,
 *    case- and accent-insensitively, for names of 4+ letters;
 *  - if the product name also mentions the species it already references
 *    (e.g. "Ayous / Sapele mix") it is NOT a contradiction;
 *  - exactly one distinct published species matched => `fix`; more than one
 *    => `skip` (ambiguous), never auto-changed.
 *
 * Plain query-builder SQL only (no model classes) so a data migration can use it
 * safely years from now.
 */
class ProductSpeciesAudit
{
    private const MIN_NAME_LENGTH = 4;

    /**
     * @return list<array{product_id: int, product_name: string, current_species_id: int, current_species: string, action: 'fix'|'skip', new_species_id: ?int, new_species: ?string, matched: list<array{id: int, name: string}>, reason: ?string}>
     */
    public function contradictions(): array
    {
        $species = DB::table('species')->get(['id', 'common_name', 'french_name', 'trade_names', 'is_published']);
        $byId = $species->keyBy('id');

        // phrase => species ids, only published species are valid *targets*.
        $phrases = [];
        foreach ($species as $s) {
            if (! $s->is_published) {
                continue;
            }
            foreach ($this->namesOf($s) as $name) {
                $phrases[$name][$s->id] = true;
            }
        }

        $out = [];

        DB::table('products')->whereNotNull('species_id')->orderBy('id')
            ->get(['id', 'name', 'species_id'])
            ->each(function ($p) use ($phrases, $byId, &$out) {
                $haystack = ' '.$this->normalise((string) $p->name).' ';
                $matchedIds = [];

                foreach ($phrases as $phrase => $ids) {
                    if (str_contains($haystack, ' '.$phrase.' ')) {
                        $matchedIds += $ids;
                    }
                }

                $matchedIds = array_keys($matchedIds);

                if ($matchedIds === [] || in_array((int) $p->species_id, array_map('intval', $matchedIds), true)) {
                    return;
                }

                $matched = array_map(fn ($id) => ['id' => (int) $id, 'name' => (string) $byId[$id]->common_name], $matchedIds);
                $single = count($matchedIds) === 1;
                $current = $byId[$p->species_id] ?? null;

                $out[] = [
                    'product_id' => (int) $p->id,
                    'product_name' => (string) $p->name,
                    'current_species_id' => (int) $p->species_id,
                    'current_species' => (string) ($current->common_name ?? '?'),
                    'action' => $single ? 'fix' : 'skip',
                    'new_species_id' => $single ? (int) $matchedIds[0] : null,
                    'new_species' => $single ? (string) $byId[$matchedIds[0]]->common_name : null,
                    'matched' => $matched,
                    'reason' => $single ? null : 'ambiguous: product name matches '.count($matchedIds).' species',
                ];
            });

        return $out;
    }

    /** @return list<string> normalised, de-duplicated names usable as whole-phrase matches */
    private function namesOf(object $species): array
    {
        $names = [$species->common_name, $species->french_name];

        $trade = is_string($species->trade_names) ? json_decode($species->trade_names, true) : $species->trade_names;
        foreach ((array) $trade as $t) {
            if (is_string($t)) {
                $names[] = $t;
            }
        }

        return array_values(array_unique(array_filter(
            array_map(fn ($n) => $this->normalise((string) $n), $names),
            fn (string $n) => mb_strlen($n) >= self::MIN_NAME_LENGTH,
        )));
    }

    public function normalise(string $value): string
    {
        $ascii = Str::lower(Str::ascii($value));

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $ascii));
    }
}

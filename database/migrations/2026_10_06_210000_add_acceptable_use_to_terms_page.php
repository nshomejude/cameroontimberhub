<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Append the "Acceptable use and reporting" section to the live terms page.
 * Idempotent (matched by its unique heading) and a no-op when the page is
 * missing. PageSeeder carries the same section for fresh installs.
 */
return new class extends Migration
{
    private const HEADING = '12. Acceptable use and reporting';

    public function up(): void
    {
        $row = DB::table('pages')->where('slug', 'terms')->first();

        if ($row === null || $row->data === null) {
            return;
        }

        $data = json_decode($row->data, true);
        $blocks = $data['blocks'] ?? null;

        if (! is_array($blocks)) {
            return;
        }

        foreach ($blocks as $block) {
            if (is_array($block) && ($block['type'] ?? null) === 'heading' && ($block['content'] ?? null) === self::HEADING) {
                return;
            }
        }

        $data['blocks'][] = ['type' => 'heading', 'content' => self::HEADING];
        $data['blocks'][] = ['type' => 'paragraph', 'content' => 'You must not post unlawful, deceptive, abusive or infringing content, or offer illegal timber, on the Platform.'];
        $data['blocks'][] = ['type' => 'list', 'items' => [
            'You can block other users, and you can report messages, listings, companies and users, from the website and the mobile app',
            'Reports are reviewed by Cameroon Timber Hub staff',
            'Staff may remove content and may suspend or restrict accounts',
            'To contact us about a report or about content on the Platform, write to info@cameroontimberhub.com',
        ]];

        DB::table('pages')->where('slug', 'terms')->update([
            'data' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
    }

    public function down(): void
    {
        // Intentionally irreversible: content edits are not rolled back.
    }
};

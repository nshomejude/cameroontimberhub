<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * One-off, idempotent: stamps `email_verified_at` on every user that existed
 * before email verification was enforced, so nobody already on the platform is
 * locked out of trading by the new `email.verified` gate.
 *
 * Run it ONCE at deploy, immediately after the code ships, with the deploy
 * timestamp as the cutoff so accounts registered after the switch-over (which
 * must verify for real) are never stamped by a later re-run:
 *
 *     php artisan users:backfill-email-verified --before="2026-10-07 09:00:00"
 *
 * Without --before the cutoff is "now" (a warning is printed). Only rows where
 * `email_verified_at IS NULL` are touched; verified users are never rewritten.
 */
class BackfillEmailVerified extends Command
{
    protected $signature = 'users:backfill-email-verified {--before= : Only users created before this timestamp (default: now)}';

    protected $description = 'Stamp email_verified_at on existing users so the email-verification gate does not lock them out.';

    public function handle(): int
    {
        $before = $this->option('before');

        if ($before === null || $before === '') {
            $cutoff = now();
            $this->warn('No --before given: using now(). Pass the deploy timestamp to protect users registered after the switch-over.');
        } else {
            try {
                $cutoff = Carbon::parse($before);
            } catch (\Throwable) {
                $this->error("Could not parse --before value: {$before}");

                return self::FAILURE;
            }
        }

        $updated = User::query()
            ->whereNull('email_verified_at')
            ->where('created_at', '<', $cutoff)
            ->update(['email_verified_at' => now()]);

        $this->info("Stamped email_verified_at on {$updated} existing user(s) created before {$cutoff->toDateTimeString()}.");

        return self::SUCCESS;
    }
}

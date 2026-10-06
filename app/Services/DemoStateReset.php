<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Driver;
use App\Models\NotificationPreference;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Puts the one-click demo accounts back into their pristine state so reviewers
 * do not inherit each other's changes (locale switched to zh_CN, fleet vehicles
 * retired, notification channels muted).
 *
 * Strictly scoped: it only ever touches users whose email is one of the
 * configured `demo.personas` emails and the companies those users are members
 * of. Anything else -- real users, real companies -- is never read or written.
 * Every step is an idempotent UPDATE, cheap enough to run on every demo login.
 */
class DemoStateReset
{
    public const LOCALE = 'en';

    /** @return list<string> */
    public static function personaEmails(): array
    {
        return array_values(array_filter(array_map(
            fn ($p) => is_array($p) ? ($p['email'] ?? null) : null,
            (array) config('demo.personas', []),
        )));
    }

    private function personaName(User $user): ?string
    {
        foreach ((array) config('demo.personas', []) as $persona) {
            if (is_array($persona) && ($persona['email'] ?? null) === $user->email) {
                return $persona['name'] ?? null;
            }
        }

        return null;
    }

    /** Reset every demo persona user; returns how many users were reset. */
    public function resetAll(): int
    {
        $count = 0;

        User::query()->whereIn('email', self::personaEmails())->each(function (User $user) use (&$count): void {
            $this->resetUser($user);
            $count++;
        });

        return $count;
    }

    /** Reset one user. A non-persona user is left untouched (returns false). */
    public function resetUser(User $user): bool
    {
        if (! in_array($user->email, self::personaEmails(), true)) {
            return false;
        }

        DB::transaction(function () use ($user): void {
            // Restore the persona's display name and wipe free-form profile
            // fields, so one reviewer's edits never persist for the next.
            $profile = [
                'locale' => self::LOCALE,
                'job_title' => null,
                'country' => null,
                'timezone' => null,
                'bio' => null,
                'avatar_path' => null,
            ];
            $name = $this->personaName($user);
            if ($name !== null) {
                $profile['name'] = $name;
            }
            $profile = array_intersect_key($profile, array_flip(Schema::getColumnListing('users')));

            $dirty = array_filter($profile, fn ($v, $k) => $user->getAttribute($k) !== $v, ARRAY_FILTER_USE_BOTH);
            if ($dirty !== []) {
                User::query()->whereKey($user->getKey())->update($dirty);
                foreach ($dirty as $k => $v) {
                    $user->setAttribute($k, $v);
                }
                $user->syncOriginal();
            }

            NotificationPreference::query()->where('user_id', $user->getKey())->update([
                'channels' => json_encode(['push' => true, 'email' => true]),
                'types' => json_encode(array_fill_keys(NotificationPreference::TYPE_KEYS, true)),
            ]);

            $companyIds = DB::table('company_user')->where('user_id', $user->getKey())->pluck('company_id');

            if ($companyIds->isNotEmpty()) {
                Vehicle::query()->whereIn('company_id', $companyIds)->where('is_active', false)->update(['is_active' => true]);
                Driver::query()->whereIn('company_id', $companyIds)->where('is_active', false)->update(['is_active' => true]);
            }
        });

        return true;
    }
}

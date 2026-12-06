<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Driver;
use App\Models\NotificationPreference;
use App\Models\User;
use App\Models\Vehicle;
use Spatie\Permission\Models\Role;
use Illuminate\Support\Facades\DB;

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

        if ($user->email === (string) config('demo.personas.admin.email')) {
            self::ensureAdminRoleAndTwoFactor($user);
        }

        DB::transaction(function () use ($user): void {
            if ($user->locale !== self::LOCALE) {
                User::query()->whereKey($user->getKey())->update(['locale' => self::LOCALE]);
                $user->locale = self::LOCALE;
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

    /**
     * Self-heal for the demo admin persona only: keep the real super_admin
     * role (falling back to `admin` if the seeder has not created it) and a
     * confirmed 2FA state, so the demo login always reaches /admin without a
     * challenge. Never called for any other user.
     */
    private static function ensureAdminRoleAndTwoFactor(User $user): void
    {
        if (! $user->hasAnyRole(['super_admin'])) {
            $role = Role::where('name', 'super_admin')->where('guard_name', 'web')->first()
                ?? Role::where('name', 'admin')->where('guard_name', 'web')->first();

            if ($role !== null && ! $user->hasRole($role)) {
                $user->assignRole($role);
            }
        }

        self::ensureAdminTwoFactor($user);
    }

    /**
     * Make the demo admin's staff 2FA "confirmed" using a throwaway TOTP
     * secret that is random, never printed and never known to anyone. Only
     * written when not already confirmed, so it is idempotent.
     */
    public static function ensureAdminTwoFactor(User $user): void
    {
        if ($user->hasTwoFactorEnabled()) {
            return;
        }

        $user->forceFill([
            'two_factor_secret' => app(\PragmaRX\Google2FA\Google2FA::class)->generateSecretKey(),
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => null,
        ])->save();
    }
}

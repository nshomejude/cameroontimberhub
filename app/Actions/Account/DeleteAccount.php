<?php

declare(strict_types=1);

namespace App\Actions\Account;

use App\Enums\CompanyStatus;
use App\Enums\CompanyUserRole;
use App\Enums\DisputeStatus;
use App\Enums\OrderStatus;
use App\Enums\ProductStatus;
use App\Enums\SubscriptionStatus;
use App\Exceptions\Api\ApiException;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Self-service account deletion (App Store / Play Store requirement), shared
 * by `DELETE /api/v1/auth/me` and the web `POST /account/delete`.
 *
 * `User` has no SoftDeletes, and orders, quotes, RFQs and messages all point
 * at the users row — so the row is KEPT and anonymised rather than removed:
 * every foreign key stays valid, and nothing left on it identifies a person.
 *
 * Companies: a non-owner (or co-owner) is simply detached. The SOLE owner of
 * a company that still has other members is refused (409
 * `transfer_ownership_first`) — deleting them would leave a company nobody
 * can manage. A company whose only member is this user is archived along with
 * its products (never deleted: its orders and quotes still reference it).
 *
 * Staff accounts cannot self-delete (403) — they are offboarded by an admin.
 */
class DeleteAccount
{
    public const DELETED_NAME = 'Deleted user';

    /** Throws ApiException (403 / 409) when the account may not be deleted. */
    public function assertDeletable(User $user): void
    {
        \App\Support\DemoPersonas::assertNotDemo($user, __('Demo accounts cannot be deleted.'));

        if ($user->isStaff()) {
            throw new ApiException(403, 'staff_cannot_self_delete', __('Staff accounts cannot be deleted from here. Ask an administrator.'));
        }

        foreach ($user->companies()->get() as $company) {
            if ($this->isSoleOwner($user, $company)) {
                $open = $this->openItems($company);
                if ($open !== []) {
                    throw new ApiException(409, 'resolve_open_obligations_first', __('You are the only owner of :company and it still has open items: :items. Resolve them (complete or cancel the orders, close disputes, cancel the subscription) or transfer ownership before deleting your account.', ['company' => $company->name, 'items' => implode(', ', $open)]));
                }
            }

            if ($this->blocksDeletion($user, $company)) {
                throw new ApiException(409, 'transfer_ownership_first', __('You are the only owner of :company, which has other members. Transfer ownership before deleting your account.', ['company' => $company->name]));
            }
        }
    }

    /**
     * Re-authentication: current password, plus a TOTP or recovery code when
     * the account has 2FA (step-up). Throws a ValidationException keyed
     * `password` / `code` so API and web render it like any field error.
     */
    public function assertReauthenticated(User $user, ?string $password, ?string $code = null, ?string $recoveryCode = null): void
    {
        if (! Hash::check((string) $password, (string) $user->password)) {
            throw ValidationException::withMessages([
                'password' => __('The provided password does not match your current password.'),
            ]);
        }

        if ($user->hasTwoFactorEnabled()) {
            $ok = (filled($code) && $user->verifyTwoFactorCode((string) $code))
                || (filled($recoveryCode) && $user->consumeRecoveryCode((string) $recoveryCode));

            if (! $ok) {
                throw ValidationException::withMessages([
                    'code' => __('Enter a valid two-factor authentication code (or a recovery code) to confirm.'),
                ]);
            }
        }
    }

    /**
     * What stops a sole owner deleting: open orders, unresolved disputes and a
     * live subscription of that company. Empty when nothing blocks.
     *
     * @return list<string>
     */
    private function openItems(Company $company): array
    {
        $items = [];

        $orders = $company->hasMany(\App\Models\Order::class)
            ->whereNotIn('status', [OrderStatus::Completed->value, OrderStatus::Cancelled->value])->count();
        if ($orders > 0) {
            $items[] = "{$orders} open order(s)";
        }

        $disputes = \App\Models\Dispute::query()
            ->whereNotIn('status', [DisputeStatus::Resolved->value, DisputeStatus::Closed->value])
            ->where(fn ($q) => $q->where('raised_by_company_id', $company->getKey())->orWhere('respondent_company_id', $company->getKey()))
            ->count();
        if ($disputes > 0) {
            $items[] = "{$disputes} open dispute(s)";
        }

        $subs = $company->subscriptions()
            ->whereIn('status', [SubscriptionStatus::Active->value, SubscriptionStatus::Trialing->value, SubscriptionStatus::PastDue->value])
            ->count();
        if ($subs > 0) {
            $items[] = 'an active subscription';
        }

        return $items;
    }

    public function __invoke(User $user): void
    {
        $this->assertDeletable($user);

        DB::transaction(function () use ($user): void {
            $archived = [];
            $detached = [];

            foreach ($user->companies()->get() as $company) {
                $others = $company->users()->whereKeyNot($user->getKey())->count();

                if ($others === 0) {
                    $company->products()->where('status', '!=', ProductStatus::Archived->value)
                        ->update(['status' => ProductStatus::Archived->value]);
                    $company->forceFill(['status' => CompanyStatus::Archived])->save();
                    $archived[] = $company->getKey();
                }

                $detached[] = $company->getKey();
            }

            $user->companies()->detach();
            $user->tokens()->delete();
            $user->deviceTokens()->delete();
            $user->notifications()->delete();
            $user->notificationPreference()->delete();
            $user->favorites()->delete();
            $user->follows()->delete();
            $user->syncRoles([]);

            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $user->getKey())->delete();
            }

            $columns = Schema::getColumnListing('users');
            $originalId = $user->getKey();
            $avatarPath = $user->avatar_path;

            $user->forceFill(array_intersect_key([
                'name' => self::DELETED_NAME,
                'email' => "deleted-{$originalId}@deleted.invalid",
                'phone' => null,
                'avatar_path' => null,
                'password' => Str::random(64),
                'remember_token' => null,
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
                'last_login_ip' => null,
                'last_login_user_agent' => null,
                'known_login_ips' => null,
            ], array_flip($columns)))->save();

            if ($avatarPath) {
                Storage::disk('public')->delete($avatarPath);
            }

            activity()
                ->performedOn($user)
                ->causedBy($user)
                ->withProperties(['detached_company_ids' => $detached, 'archived_company_ids' => $archived])
                ->log('account_deleted');
        });
    }

    /** Owner with no other owner (regardless of other members). */
    private function isSoleOwner(User $user, Company $company): bool
    {
        $role = $company->pivot?->role;
        $role = $role instanceof CompanyUserRole ? $role->value : $role;

        return $role === CompanyUserRole::Owner->value
            && $company->users()->whereKeyNot($user->getKey())->wherePivot('role', CompanyUserRole::Owner->value)->count() === 0;
    }

    private function blocksDeletion(User $user, Company $company): bool
    {
        $role = $company->pivot?->role;
        $role = $role instanceof CompanyUserRole ? $role->value : $role;

        if ($role !== CompanyUserRole::Owner->value) {
            return false;
        }

        $others = $company->users()->whereKeyNot($user->getKey());
        $otherOwners = (clone $others)->wherePivot('role', CompanyUserRole::Owner->value)->count();

        return $otherOwners === 0 && $others->count() > 0;
    }
}

<?php

namespace App\Http\Resources\Api\V1;

use App\Enums\CompanyUserRole;
use App\Http\Middleware\EnsureBuyerAccount;
use App\Models\Company;
use App\Models\CompanyDocument;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

/**
 * The authenticated account, as the mobile client may see it.
 *
 * This resource now carries the RBAC foundation the buyer/supplier/staff
 * mobile client needs: which of the three populations the account belongs
 * to, its raw spatie role names, its resolved company (for a supplier), and
 * a `capabilities` list the client can branch its UI on without
 * re-deriving the server's authorisation rules itself.
 *
 * `role` resolution mirrors EnsureBuyerAccount's "where does this user
 * belong" rule: platform staff first, then company membership, then plain
 * buyer. A user can theoretically be both staff and a company member —
 * staff wins, because /admin access implies the wider authority.
 *
 * `capabilities` is a short, explicitly-documented list. Every entry is
 * either backed by a real Gate/Policy check (noted inline) or is an
 * ad-hoc boolean computed here because no named policy exists yet for that
 * action on the buyer/supplier population — see the docblocks below. Do not
 * add an entry without saying which it is.
 *
 * @mixin User
 */
class UserResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;

        $role = self::resolveRole($user);
        $company = $role === 'supplier' ? self::resolveCompany($user) : null;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'locale' => $this->locale,
            'job_title' => $this->job_title,
            'country' => $this->country,
            'timezone' => $this->timezone,
            'bio' => $this->bio,
            'avatar_url' => $user->avatarUrl(),
            'email_verified' => $this->email_verified_at !== null,
            'email_verified_at' => $this->email_verified_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'role' => $role,
            'account_type' => self::resolveAccountType($user, $role),
            'roles' => $user->getRoleNames()->values()->all(),
            'company' => $company,
            'capabilities' => self::resolveCapabilities($user, $role, $company),
        ];
    }

    /**
     * `staff` -> `supplier` -> `buyer`, in that order. Mirrors
     * EnsureBuyerAccount's redirect rule so there is exactly one definition
     * of "which population is this user" across the web and API surfaces.
     */
    public static function resolveRole(User $user): string
    {
        if ($user->hasAnyRole(EnsureBuyerAccount::STAFF_ROLES)) {
            return 'staff';
        }

        if ($user->companies()->exists()) {
            return 'supplier';
        }

        return 'buyer';
    }

    /**
     * The account type chosen at registration (`RegisterAccount`'s
     * `account_type`), finer-grained than `role`: one of `buyer`, `supplier`,
     * `processor`, `artisan`, `logistics_partner`, `carbon_developer`,
     * `carbon_buyer`, or `staff`.
     *
     * Read from the account-capability spatie role `RegisterAccount` assigns
     * (company-forming types first, since a company member is a seller even
     * if it also holds `buyer`). An older company member that predates
     * those roles falls back to its primary company's `OrganisationType`
     * (`supplier`/`processor`/`artisan`/`carbon_developer`, `logistics` ->
     * `logistics_partner`); anything else is `buyer`.
     */
    public static function resolveAccountType(User $user, ?string $role = null): string
    {
        $role ??= self::resolveRole($user);

        if ($role === 'staff') {
            return 'staff';
        }

        $held = $user->getRoleNames()->all();

        $order = $role === 'supplier'
            ? ['supplier', 'processor', 'artisan', 'logistics_partner', 'carbon_developer']
            : ['carbon_buyer', 'buyer'];

        foreach ($order as $type) {
            if (in_array($type, $held, true)) {
                return $type;
            }
        }

        if ($role === 'supplier') {
            $type = self::resolveCompany($user)['type'] ?? null;

            return match ($type) {
                'processor', 'artisan', 'carbon_developer' => $type,
                'logistics' => 'logistics_partner',
                default => 'supplier',
            };
        }

        return 'buyer';
    }

    /**
     * The user's primary company (the one pivot row flagged `is_primary`),
     * falling back to the first company membership when none is flagged
     * primary. Returns the shape the mobile client needs: id/slug/name,
     * the user's own pivot role on that company, and the company's
     * verification status.
     *
     * @return array{id: int, slug: string, name: string, role: string, status: string, type: string|null}|null
     */
    public static function resolveCompany(User $user): ?array
    {
        $company = $user->companies()->wherePivot('is_primary', true)->first()
            ?? $user->companies()->first();

        if ($company === null) {
            return null;
        }

        return [
            'id' => $company->getKey(),
            'slug' => $company->slug,
            'name' => $company->trade_name ?: $company->legal_name,
            'role' => $company->pivot->role,
            'status' => $company->status?->value,
            'type' => $company->type?->value,
            // Pending-verification suppliers receive buyer requests but cannot act on them.
            'can_respond_to_buyers' => $company->canRespondToBuyers(),
            // Additive: {value,label} + the effective plan, see CompanyContextPayload.
            'organisation_type' => CompanyContextPayload::organisationType($company),
            'plan' => CompanyContextPayload::plan($company),
        ];
    }

    /**
     * @param  array{id: int, slug: string, name: string, role: string, status: string, type: string|null}|null  $company
     * @return list<string>
     */
    public static function resolveCapabilities(User $user, string $role, ?array $company): array
    {
        $capabilities = [];

        // -- staff --------------------------------------------------------
        // Real: backs User::canAccessPanel('admin') / EnsureBuyerAccount's
        // staff redirect. Not an invented gate — it's the exact role list
        // that already gates the Filament admin panel.
        if ($role === 'staff') {
            $capabilities[] = 'admin.access';
        }

        // -- buyer ----------------------------------------------------------
        // Ad-hoc: none of rfqs/quotes/orders/disputes/trade-assurance/
        // messaging have a named Policy for "can a buyer act on their own
        // record" — the boundary today is the `api.buyer` middleware
        // population gate plus query-level ownership scoping
        // (`rfqs.user_id`, `orders.user_id`, Conversation::scopeForBuyer).
        // These strings mirror that population gate; they are NOT backed by
        // a Gate::define or Policy method.
        if ($role === 'buyer') {
            $capabilities[] = 'rfq.create';
            $capabilities[] = 'quote.respond';
            $capabilities[] = 'order.view';
            $capabilities[] = 'dispute.file';
            $capabilities[] = 'trade_assurance.confirm';
            // Messaging is api.buyer-only today (see routes/api.php) — a
            // supplier cannot reach /conversations yet, so this capability
            // is buyer-only until that route is opened up.
            $capabilities[] = 'message.send';
        }

        // -- supplier ---------------------------------------------------
        if ($role === 'supplier' && $company !== null) {
            // Ad-hoc: ProductPolicy's `products.manage` permission is only
            // ever granted to staff roles in RolesAndPermissionsSeeder, so
            // it does not back company-member product management. This
            // mirrors CompanyUserRole::canManage() instead — owner/manager
            // pivot roles only, not `member`.
            // A logistics (carrier) company lists no products, so it never
            // advertises product management.
            if (($company['type'] ?? null) !== 'logistics'
                && in_array($company['role'], [CompanyUserRole::Owner->value, CompanyUserRole::Manager->value], true)) {
                $capabilities[] = 'product.manage';
            }

            // Real: backed by CompanyDocumentPolicy::create(), the actual
            // policy the exporter panel's document upload flow authorises
            // against.
            $primaryCompany = Company::find($company['id']);
            if ($primaryCompany !== null && Gate::forUser($user)->allows('create', [CompanyDocument::class, $primaryCompany])) {
                $capabilities[] = 'verification.upload';
            }
        }

        return $capabilities;
    }
}

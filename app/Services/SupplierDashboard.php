<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\OrganisationType;
use App\Enums\ProductStatus;
use App\Enums\QuoteStatus;
use App\Enums\RfqCompanyStatus;
use App\Models\Capacity;
use App\Models\CarbonProject;
use App\Models\Company;
use App\Models\LotTransformation;
use App\Models\Order;
use App\Models\Product;
use App\Models\Quote;
use App\Models\RfqCompany;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Every figure on the supplier's dashboard feed, as a real query — the
 * exporter-panel counterpart of BuyerDashboard.
 *
 * Ownership is resolved exactly the way SupplierApiScope already does for
 * the rest of the supplier API surface (routed RFQs via `rfq_company`,
 * quotes via `quotes.company_id`, orders via `orders.company_id`) — this
 * class is built ON TOP of SupplierApiScope rather than re-deriving those
 * boundaries, so there is exactly one definition of "what belongs to this
 * supplier's company" across `/supplier/*` and `/dashboard`.
 *
 * `stats`/`recent_orders`/`recent_quotes` are shaped like BuyerDashboard's
 * equivalents by key name (`key`/`label`/`value`/`hint`/`delta`/`icon` for
 * stats; the same resource classes for the preview lists) so the mobile
 * client's rendering code does not need a second branch per role for the
 * shared concepts.
 */
class SupplierDashboard
{
    /** How many rows the dashboard's preview lists show — same bound as BuyerDashboard. */
    public const PREVIEW = 5;

    /** How many entries the derived activity trail shows. */
    public const ACTIVITY = 6;

    public function __construct(
        private readonly SupplierApiScope $scope,
        private readonly DomesticMarketplaceService $domesticMarketplace,
    ) {}

    /* ------------------------------------------------------------ ownership */

    public function company(User $user): ?Company
    {
        return $this->scope->company($user);
    }

    public function routings(User $user): Builder
    {
        $companyId = $this->company($user)?->getKey();

        return RfqCompany::query()->where('company_id', $companyId);
    }

    public function quotes(User $user): Builder
    {
        return $this->scope->quotes($user);
    }

    public function orders(User $user): Builder
    {
        return $this->scope->orders($user);
    }

    public function products(User $user): Builder
    {
        $companyId = $this->company($user)?->getKey();

        return $companyId === null
            ? \App\Models\Product::query()->whereRaw('1 = 0')
            : \App\Models\Product::query()->where('company_id', $companyId);
    }

    /* ---------------------------------------------------------------- stats */

    /**
     * @return list<array{key: string, label: string, value: int, hint: ?string, delta: null, icon: string}>
     */
    public function stats(User $user): array
    {
        $openRfqs = (clone $this->routings($user))
            ->whereIn('status', [RfqCompanyStatus::Sent->value, RfqCompanyStatus::Viewed->value])
            ->count();

        $quotesAwaiting = (clone $this->quotes($user))
            ->whereIn('status', [QuoteStatus::Submitted->value, QuoteStatus::Viewed->value])
            ->count();

        $activeOrders = (clone $this->orders($user))
            ->whereNotIn('status', [OrderStatus::Completed->value, OrderStatus::Cancelled->value])
            ->count();

        $activeProducts = (clone $this->products($user))
            ->where('status', ProductStatus::Active->value)
            ->count();

        $company = $this->company($user);

        return [
            [
                'key' => 'open_rfqs',
                'label' => __('messages.supplier_dashboard.stat_rfqs_received'),
                'value' => $openRfqs,
                'hint' => null,
                'delta' => null,
                'icon' => 'document-text',
            ],
            [
                'key' => 'quotes_awaiting',
                'label' => __('messages.supplier_dashboard.stat_quotes_awaiting_buyer'),
                'value' => $quotesAwaiting,
                'hint' => null,
                'delta' => null,
                'icon' => 'tag',
            ],
            [
                'key' => 'active_orders',
                'label' => __('messages.supplier_dashboard.stat_active_orders'),
                'value' => $activeOrders,
                'hint' => null,
                'delta' => null,
                'icon' => 'clipboard-document-check',
            ],
            [
                'key' => 'active_products',
                'label' => __('messages.supplier_dashboard.active_products'),
                'value' => $activeProducts,
                'hint' => null,
                'delta' => null,
                'icon' => 'cube',
            ],
            [
                'key' => 'profile_completion',
                'label' => __('messages.supplier_dashboard.profile_completion'),
                'value' => $company?->calculateProfileCompletion() ?? 0,
                'hint' => null,
                'delta' => null,
                'icon' => 'user-group',
            ],
        ];
    }

    /* ------------------------------------------------------- preview lists */

    /** @return Collection<int, Order> */
    public function recentOrders(User $user, int $limit = self::PREVIEW): Collection
    {
        return (clone $this->orders($user))
            ->with(['rfq:id,reference_code', 'items:id,order_id,description,quantity,unit'])
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();
    }

    /** @return Collection<int, Quote> */
    public function recentQuotes(User $user, int $limit = self::PREVIEW): Collection
    {
        return (clone $this->quotes($user))
            ->with(['rfq:id,reference_code,buyer_email,title', 'items'])
            ->withConversationId()
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();
    }

    /**
     * Product counts by publication status, for a simple bar/summary card.
     * Empty array when the company has no products at all.
     *
     * @return array<string, int>
     */
    public function productsByStatus(User $user): array
    {
        $counts = (clone $this->products($user))
            ->selectRaw('status, COUNT(*) AS aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        return collect(ProductStatus::cases())
            ->mapWithKeys(fn (ProductStatus $status) => [$status->value => (int) ($counts[$status->value] ?? 0)])
            ->filter(fn (int $count) => $count > 0)
            ->all();
    }

    /**
     * @return array{percent: int, missing: list<string>}
     */
    public function profileCompleteness(User $user): array
    {
        $company = $this->company($user);

        if ($company === null) {
            return ['percent' => 0, 'missing' => []];
        }

        return [
            'percent' => $company->calculateProfileCompletion(),
            'missing' => $this->missingChecklistLabels($company),
        ];
    }

    /**
     * The label of every {@see \App\Filament\Exporter\Pages\OnboardingChecklist}
     * step this company has not yet completed, in the same order and wording
     * as that page — so the mobile app's "what's missing" copy matches the
     * exporter panel's checklist exactly.
     *
     * @return list<string>
     */
    private function missingChecklistLabels(Company $company): array
    {
        $company->loadMissing(['contacts', 'species', 'gallery', 'documents', 'verificationRequests']);

        $missing = [];

        $hasBasicProfile = filled($company->legal_name)
            && mb_strlen((string) $company->description) >= 50
            && filled($company->region)
            && (filled($company->city) || filled($company->website_url) || filled($company->email) || filled($company->phone));

        if (! $hasBasicProfile) {
            $missing[] = __('messages.supplier_dashboard.missing_basic_profile');
        }

        if (! in_array($company->type, [OrganisationType::Logistics, OrganisationType::CarbonDeveloper], true)
            && $company->species->isEmpty()) {
            $missing[] = __('messages.supplier_dashboard.missing_species');
        }

        if ($company->contacts->isEmpty()) {
            $missing[] = __('messages.supplier_dashboard.missing_contact');
        }

        if ($company->gallery->isEmpty()) {
            $missing[] = __('messages.supplier_dashboard.missing_gallery');
        }

        if ($company->documents->isEmpty()) {
            $missing[] = __('messages.supplier_dashboard.missing_documents');
        }

        if ($company->verificationRequests->isEmpty()) {
            $missing[] = __('messages.supplier_dashboard.missing_verification');
        }

        return $missing;
    }

    /**
     * A trail of things that really happened for this supplier — RFQ
     * routings viewed/responded and order milestone stamps — mirroring
     * BuyerDashboard::activity()'s derivation from real timestamps only.
     *
     * @return list<array{type: string, label: string, detail: string, at: string, reference: ?string, icon: string, tone: string}>
     */
    public function activity(User $user, int $limit = self::ACTIVITY): array
    {
        $entries = [];

        foreach ($this->recentQuotes($user, $limit) as $quote) {
            if ($quote->submitted_at === null) {
                continue;
            }

            $entries[] = [
                'at' => $quote->submitted_at,
                'type' => 'quote_submitted',
                'label' => __('messages.supplier_dashboard.quote_submitted'),
                'detail' => $quote->reference_code.' · '.($quote->rfq?->reference_code ?? ''),
                'reference' => $quote->reference_code,
                'icon' => 'document-text',
                'tone' => 'timber',
            ];
        }

        foreach ($this->recentOrders($user, $limit) as $order) {
            $stamp = collect([
                'completed' => $order->completed_at,
                'cancelled' => $order->cancelled_at,
                'delivered' => $order->delivered_at,
                'shipped' => $order->shipped_at,
                'in_production' => $order->production_started_at,
                'confirmed' => $order->confirmed_at,
                'awarded' => $order->awarded_at,
            ])->filter()->sortDesc();

            if ($stamp->isEmpty()) {
                continue;
            }

            $entries[] = [
                'at' => $stamp->first(),
                'type' => 'order_status_changed',
                'label' => __('messages.account.activity_order_status', [
                    'status' => mb_strtolower(__('messages.enums.order_status.'.$stamp->keys()->first())),
                ]),
                'detail' => $order->reference_code,
                'reference' => $order->reference_code,
                'icon' => 'clipboard-document-check',
                'tone' => 'forest',
            ];
        }

        usort($entries, fn (array $a, array $b) => $b['at']->getTimestamp() <=> $a['at']->getTimestamp());

        return collect(array_slice($entries, 0, $limit))
            ->map(fn (array $entry) => [
                'type' => $entry['type'],
                'label' => $entry['label'],
                'detail' => $entry['detail'],
                'at' => $entry['at']->toIso8601String(),
                'reference' => $entry['reference'],
                'icon' => $entry['icon'],
                'tone' => $entry['tone'],
            ])
            ->values()
            ->all();
    }

    /** True when this supplier's company has no activity at all. */
    public function isEmpty(User $user): bool
    {
        return ! $this->routings($user)->exists()
            && ! $this->quotes($user)->exists()
            && ! $this->orders($user)->exists();
    }

    /* --------------------------------------------------------- type_stats */

    /**
     * Additive, per-Company::type stats appended to the dashboard payload
     * under a NEW top-level `type_stats` key — the existing `stats`/
     * `recent_orders`/etc keys are untouched. Empty for a plain export
     * supplier (no `type`, or `type === Supplier`) so today's response for
     * that persona is unchanged.
     *
     * @return list<array{key: string, label: string, value: int|float, icon: string}>
     */
    public function typeSpecificStats(User $user): array
    {
        $company = $this->company($user);

        if ($company === null || in_array($company->type, [null, OrganisationType::Supplier], true)) {
            return [];
        }

        return $this->normaliseTypeStats(match ($company->type) {
            OrganisationType::Processor => $this->processorTypeStats($company),
            OrganisationType::Manufacturer => $this->manufacturerTypeStats($company),
            OrganisationType::Artisan => $this->artisanTypeStats($company),
            OrganisationType::Retailer => $this->retailerTypeStats($company),
            OrganisationType::CarbonDeveloper => $this->carbonDeveloperTypeStats($company),
            OrganisationType::Logistics => $this->logisticsTypeStats($company),
            default => [],
        });
    }

    /**
     * Location moved out of `type_stats` (it is not a metric). Always present
     * on the dashboard payload; both fields null when there is no company.
     *
     * @return array{region: ?string, city: ?string}
     */
    public function location(User $user): array
    {
        $company = $this->company($user);

        return ['region' => $company?->region ?: null, 'city' => $company?->city ?: null];
    }

    /** @return list<array{key: string, label: string, value: int, kind: string, icon: string}> */
    private function logisticsTypeStats(Company $company): array
    {
        $assigned = \App\Models\Shipment::query()->where('carrier_company_id', $company->id)->count();

        return [
            ['key' => 'shipments_assigned', 'label' => __('messages.supplier_dashboard.shipments_assigned'), 'value' => $assigned, 'icon' => 'truck'],
        ];
    }

    /**
     * Normalise to the stable v2 shape {key, label, value, kind, icon}: kind is
     * derived from the value type unless given, and duplicate keys are dropped.
     *
     * @param  list<array<string, mixed>>  $stats
     * @return list<array{key: string, label: string, value: mixed, kind: string, icon: string}>
     */
    private function normaliseTypeStats(array $stats): array
    {
        $seen = [];
        $out = [];

        foreach ($stats as $stat) {
            if (isset($seen[$stat['key']])) {
                continue;
            }
            $seen[$stat['key']] = true;
            $stat['kind'] = $stat['kind'] ?? match (true) {
                is_bool($stat['value']) => 'bool',
                is_int($stat['value']), is_float($stat['value']) => 'count',
                default => 'text',
            };
            $out[] = $stat;
        }

        return $out;
    }

    /** @return list<array{key: string, label: string, value: int|float, icon: string}> */
    private function processorTypeStats(Company $company): array
    {
        $capacities = Capacity::query()->where('owner_type', Company::class)->where('owner_id', $company->id)->count();
        $transformations = LotTransformation::query()->where('processor_company_id', $company->id)->count();
        $outputVolume = (float) LotTransformation::query()->where('processor_company_id', $company->id)->sum('output_volume_m3');

        return [
            ['key' => 'capacities', 'label' => __('messages.supplier_dashboard.declared_capacities'), 'value' => $capacities, 'icon' => 'cog-6-tooth'],
            ['key' => 'transformations', 'label' => __('messages.supplier_dashboard.lot_transformations'), 'value' => $transformations, 'icon' => 'arrow-path'],
            ['key' => 'output_volume_m3', 'label' => __('messages.supplier_dashboard.total_output_m3'), 'value' => round($outputVolume, 2), 'icon' => 'cube'],
        ];
    }

    /** @return list<array{key: string, label: string, value: int|float, icon: string}> */
    private function manufacturerTypeStats(Company $company): array
    {
        $capacities = Capacity::query()->where('owner_type', Company::class)->where('owner_id', $company->id)->count();
        $activeProducts = Product::query()->where('company_id', $company->id)->where('status', ProductStatus::Active->value)->count();

        return [
            ['key' => 'capacities', 'label' => __('messages.supplier_dashboard.declared_capacities'), 'value' => $capacities, 'icon' => 'cog-6-tooth'],
            ['key' => 'active_products', 'label' => __('messages.supplier_dashboard.active_products'), 'value' => $activeProducts, 'icon' => 'cube'],
        ];
    }

    /** @return list<array{key: string, label: string, value: int|float, icon: string}> */
    private function artisanTypeStats(Company $company): array
    {
        $activeProducts = Product::query()->where('company_id', $company->id)->where('status', ProductStatus::Active->value)->count();

        return [
            ['key' => 'active_products', 'label' => __('messages.supplier_dashboard.active_products'), 'value' => $activeProducts, 'icon' => 'cube'],
        ];
    }

    /** @return list<array{key: string, label: string, value: int|float|string, icon: string}> */
    private function retailerTypeStats(Company $company): array
    {
        $activeProducts = Product::query()->where('company_id', $company->id)->where('status', ProductStatus::Active->value)->count();

        $visibleOnLocalMarket = $this->domesticMarketplace->base()->where('products.company_id', $company->id)->exists();

        return [
            ['key' => 'active_products', 'label' => __('messages.supplier_dashboard.active_products'), 'value' => $activeProducts, 'icon' => 'cube'],
            ['key' => 'local_market_visible', 'label' => __('messages.supplier_dashboard.local_market_visible'), 'value' => $visibleOnLocalMarket, 'kind' => 'bool', 'icon' => 'eye'],
        ];
    }

    /**
     * The exact reasons a Retailer/Artisan's own products do or don't
     * appear in `DomesticMarketplaceService::base()` — every predicate
     * `Company::scopePubliclyVisible()` checks, named individually so the
     * app can render a "why you're not listed yet" checklist rather than a
     * bare boolean. `null` for any other Company::type, since this concept
     * only applies to the two local-market-facing org types.
     *
     * @return array{visible: bool, missing: list<string>}|null
     */
    public function localMarketVisibility(User $user): ?array
    {
        $company = $this->company($user);

        if ($company === null || ! in_array($company->type, [OrganisationType::Retailer, OrganisationType::Artisan], true)) {
            return null;
        }

        $company->loadMissing(['species', 'contacts', 'verificationBadges']);

        $missing = array_values(array_filter([
            filled($company->logo_path) ? null : 'logo',
            filled($company->description) ? null : 'description',
            filled($company->region) ? null : 'region',
            $company->species->isNotEmpty() ? null : 'species',
            $company->contacts->isNotEmpty() ? null : 'contact',
            $company->verificationBadges->contains(fn ($b) => $b->status === \App\Enums\BadgeStatus::Active) ? null : 'verification_badge',
        ]));

        return ['visible' => $missing === [], 'missing' => $missing];
    }

    /** @return list<array{key: string, label: string, value: int|float, icon: string}> */
    private function carbonDeveloperTypeStats(Company $company): array
    {
        $projects = CarbonProject::query()->where('company_id', $company->id)->count();
        $areaHectares = (float) CarbonProject::query()->where('company_id', $company->id)->sum('area_hectares');
        $estimatedCreditsPerYear = (float) CarbonProject::query()->where('company_id', $company->id)->sum('estimated_credits_per_year');

        return [
            ['key' => 'carbon_projects', 'label' => __('messages.supplier_dashboard.carbon_projects'), 'value' => $projects, 'icon' => 'globe-alt'],
            ['key' => 'area_hectares', 'label' => __('messages.supplier_dashboard.area_hectares'), 'value' => round($areaHectares, 2), 'icon' => 'map'],
            ['key' => 'estimated_credits_per_year', 'label' => __('messages.supplier_dashboard.estimated_credits_per_year'), 'value' => round($estimatedCreditsPerYear, 2), 'icon' => 'chart-bar'],
        ];
    }
}

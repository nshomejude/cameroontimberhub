<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Enums\PaymentProvider;
use App\Models\Plan;
use Illuminate\View\View;

/**
 * The public /pricing page — a segmented, informational catalogue covering
 * the 8 customer entry points defined in docs/PRICING_SPEC.md §24 (Buy
 * timber / Sell timber locally / Deal timber / Export timber / Buy
 * internationally / Verify & comply / Analyze the market / Learn).
 *
 * Scope, stated plainly (see docs/GAP_PLAN.md item 0.9 / 0.9b): all 8
 * segments are now backed by live, admin-manageable data in the `plans`
 * table (each row carries a `segment` column — `Plan::forSegment($id)` —
 * editable via `app/Filament/Resources/Plans/`). This remains DISPLAY
 * ONLY: none of it is wired to checkout, billing, subscriptions,
 * entitlement enforcement, tax calculation, or invoicing yet. Only the
 * domestic supplier ("sell") and domestic buyer ("buy") segments drive a
 * real feature-gate boolean set (`verified_badge`, `leads_receive`,
 * `featured`, `api`, `max_gallery`) enforced elsewhere in the app (e.g.
 * `companies.plan_id`); the other 6 segments' `Plan` rows carry their
 * feature bullets as a flat `{"bullets": [...]}"` list with no gates
 * behind them yet. Every CTA in those sections points at registration or
 * contact, never a live payment flow, so the page never claims to sell
 * something that doesn't yet exist to be sold. Building real checkout and
 * wiring the remaining 6 segments' plans to entitlements is tracked
 * separately as 0.9b, blocked on a real payment-provider decision.
 */
class PricingController extends Controller
{
    public function index(): View
    {
        return view('public.pricing', [
            'supplierPlans' => Plan::active()->forSegment('sell')->get(),
            'buyerPlans' => Plan::active()->forSegment('buy')->get(),
            'dealerPlans' => Plan::active()->forSegment('deal')->get(),
            'exporterPlans' => Plan::active()->forSegment('export')->get(),
            'buyInternationalPlans' => Plan::active()->forSegment('buy-international')->get(),
            'verifyComplyPlans' => Plan::active()->forSegment('verify-comply')->get(),
            'analyzePlans' => Plan::active()->forSegment('analyze')->get(),
            'learnPlans' => Plan::active()->forSegment('learn')->get(),
            'segments' => $this->segments(),
            'gateways' => $this->enabledGateways(),
        ]);
    }

    /**
     * Labels of the payment gateways that are actually live (credentials present
     * and switched on in the admin payment settings) — never a gateway that is
     * merely supported in code.
     *
     * @return list<string>
     */
    private function enabledGateways(): array
    {
        $labels = [];

        foreach (PaymentProvider::cases() as $provider) {
            try {
                $class = config("payments.providers.{$provider->value}");
                if ($class !== null && app($class)->isConfigured()) {
                    $labels[] = $provider->label();
                }
            } catch (\Throwable) {
                // A misconfigured gateway is simply not listed.
            }
        }

        return $labels;
    }

    /**
     * Segment metadata (id/label/eyebrow/intro) for all 8 /pricing
     * sections. Every segment's plans now come from the live `Plan` model
     * (passed to the view above, keyed per segment) — none of these
     * arrays carry hardcoded plan content any longer.
     *
     * @return array<string, array{id: string, label: string, eyebrow: string, intro: string, plans: array{}}>
     */
    private function segments(): array
    {
        // Labels, eyebrows and intros are translated in lang/{locale}/site.php
        // (site.pricing_segments.*); the plans themselves render live in the view.
        $ids = ['buy', 'sell', 'deal', 'export', 'buy-international', 'verify-comply', 'analyze', 'learn'];

        $segments = [];
        foreach ($ids as $id) {
            $segments[$id] = [
                'id' => $id,
                'label' => __("site.pricing_segments.$id.label"),
                'eyebrow' => __("site.pricing_segments.$id.eyebrow"),
                'intro' => __("site.pricing_segments.$id.intro"),
                'plans' => [], // rendered live from the per-segment plan collections in the view
            ];
        }

        return $segments;
    }
}
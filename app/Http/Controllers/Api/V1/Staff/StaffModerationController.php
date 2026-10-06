<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Staff;

use App\Domain\Catalog\Commands\PublishProductCommand;
use App\Domain\Catalog\ProductPublishingRules;
use App\Enums\ProductStatus;
use App\Enums\RfqStatus;
use App\Exceptions\Api\ApiException;
use App\Http\Requests\Api\V1\Staff\StaffReasonRequest;
use App\Models\CompanyInquiry;
use App\Models\Product;
use App\Models\Rfq;
use App\Services\InquiryTriageService;
use App\Services\RfqTriageService;
use App\Support\Agent\AgentPrincipal;
use App\Support\Bus\CommandBus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Staff moderation queues for the mobile app — the API twin of the admin
 * Products / Inquiries / RFQs resources.
 *
 *  - inquiries: InquiryTriageService (approve / reject {reason} / spam),
 *    `inquiries.review`.
 *  - rfqs: RfqTriageService (approve — which also auto-routes, as in the
 *    admin — / reject {reason} / spam), `rfqs.triage`.
 *  - products: publish / unpublish through the SAME seam the supplier API and
 *    exporter panel use (ProductPublishingRules gates + PublishProductCommand,
 *    so ProductObserver side-effects fire), `products.manage` (or
 *    `agent-submissions.moderate` for agent-sourced listings). The admin has
 *    no product "reject" flow, so none is exposed here.
 *
 * Illegal transitions (the services throw RuntimeException) are 422
 * `invalid_transition`. The triage services activity-log with the staff actor.
 */
class StaffModerationController extends StaffAdminController
{
    public function __construct(
        private readonly InquiryTriageService $inquiries,
        private readonly RfqTriageService $rfqs,
        private readonly CommandBus $bus,
    ) {}

    /* --------------------------------------------------------------- lists */

    public function index(Request $request, string $kind): JsonResponse
    {
        $perPage = $this->perPage($request);

        if ($kind === 'products') {
            $this->requirePermission($request, 'products.manage', 'agent-submissions.moderate');
            $request->validate(['status' => ['nullable', Rule::enum(ProductStatus::class)], 'per_page' => ['nullable', 'integer', 'min:1']]);

            $page = Product::query()
                ->with(['company:id,legal_name,trade_name', 'species:id,common_name'])
                ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
                ->orderByDesc('created_at')->orderByDesc('id')
                ->paginate($perPage);

            return $this->paginated($page, fn (Product $p): array => $this->product($p));
        }

        $request->validate(['status' => ['nullable', Rule::enum(RfqStatus::class)], 'per_page' => ['nullable', 'integer', 'min:1']]);

        if ($kind === 'inquiries') {
            $this->requirePermission($request, 'inquiries.review');

            $page = CompanyInquiry::query()
                ->with('company:id,legal_name,trade_name')
                ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
                ->orderByDesc('created_at')->orderByDesc('id')
                ->paginate($perPage);

            return $this->paginated($page, fn (CompanyInquiry $i): array => $this->inquiry($i));
        }

        $this->requirePermission($request, 'rfqs.triage');

        $page = Rfq::query()
            ->with('items')
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate($perPage);

        return $this->paginated($page, fn (Rfq $r): array => $this->rfq($r));
    }

    /* ------------------------------------------------- inquiries & RFQs */

    public function approve(Request $request, string $kind, int $id): JsonResponse
    {
        if ($kind === 'inquiries') {
            $this->requirePermission($request, 'inquiries.review');
            $inquiry = CompanyInquiry::query()->findOrFail($id);
            $this->transition(fn () => $this->inquiries->approve($inquiry, $request->user()));

            return response()->json(['message' => 'Inquiry approved.', 'data' => $this->inquiry($inquiry->refresh()->load('company:id,legal_name,trade_name'))]);
        }

        $this->requirePermission($request, 'rfqs.triage');
        $rfq = Rfq::query()->findOrFail($id);
        $routed = $this->transition(fn () => $this->rfqs->approve($rfq, $request->user()));

        return response()->json([
            'message' => 'RFQ approved.',
            'data' => $this->rfq($rfq->refresh()->load('items')) + ['auto_routed_to' => (int) $routed],
        ]);
    }

    public function reject(StaffReasonRequest $request, string $kind, int $id): JsonResponse
    {
        $reason = $request->validated('reason');

        if ($kind === 'inquiries') {
            $this->requirePermission($request, 'inquiries.review');
            $inquiry = CompanyInquiry::query()->findOrFail($id);
            $this->transition(fn () => $this->inquiries->reject($inquiry, $reason, $request->user()));

            return response()->json(['message' => 'Inquiry rejected.', 'data' => $this->inquiry($inquiry->refresh()->load('company:id,legal_name,trade_name'))]);
        }

        $this->requirePermission($request, 'rfqs.triage');
        $rfq = Rfq::query()->findOrFail($id);
        $this->transition(fn () => $this->rfqs->reject($rfq, $reason, $request->user()));

        return response()->json(['message' => 'RFQ rejected.', 'data' => $this->rfq($rfq->refresh()->load('items'))]);
    }

    public function spam(Request $request, string $kind, int $id): JsonResponse
    {
        if ($kind === 'inquiries') {
            $this->requirePermission($request, 'inquiries.review');
            $inquiry = CompanyInquiry::query()->findOrFail($id);
            $this->transition(fn () => $this->inquiries->markSpam($inquiry, $request->user()));

            return response()->json(['message' => 'Inquiry marked as spam.', 'data' => $this->inquiry($inquiry->refresh()->load('company:id,legal_name,trade_name'))]);
        }

        $this->requirePermission($request, 'rfqs.triage');
        $rfq = Rfq::query()->findOrFail($id);
        $this->transition(fn () => $this->rfqs->markSpam($rfq, $request->user()));

        return response()->json(['message' => 'RFQ marked as spam.', 'data' => $this->rfq($rfq->refresh()->load('items'))]);
    }

    /* ------------------------------------------------------------ products */

    public function publish(Request $request, int $id): JsonResponse
    {
        $this->requirePermission($request, 'products.manage', 'agent-submissions.moderate');
        $product = Product::query()->with('company')->findOrFail($id);
        $this->requireProductPermission($request, $product);

        if ($product->status !== ProductStatus::Draft) {
            throw $this->invalidTransition("Cannot publish a product that is {$product->status->value}.");
        }

        // Same publish gate as the supplier API / exporter panel.
        if (($reason = ProductPublishingRules::companyPublishBlock($product->company)) !== null) {
            throw new ApiException(409, 'company_cannot_publish', $reason);
        }

        $gaps = ProductPublishingRules::qualityGaps(ProductPublishingRules::mergedAttributes($product, []));
        if ($gaps !== []) {
            throw ValidationException::withMessages($gaps);
        }

        $updated = $this->bus->dispatch(new PublishProductCommand(
            ['status' => ProductStatus::Active->value, 'needs_review' => false],
            $product->getKey(),
        ));

        $this->logProduct($request, $updated, 'product_published', 'Product published by staff');

        return response()->json(['message' => 'Product published.', 'data' => $this->product($updated->refresh()->load(['company:id,legal_name,trade_name', 'species:id,common_name']))]);
    }

    public function unpublish(Request $request, int $id): JsonResponse
    {
        $this->requirePermission($request, 'products.manage', 'agent-submissions.moderate');
        $product = Product::query()->findOrFail($id);
        $this->requireProductPermission($request, $product);

        if ($product->status !== ProductStatus::Active) {
            throw $this->invalidTransition("Cannot unpublish a product that is {$product->status->value}.");
        }

        $updated = $this->bus->dispatch(new PublishProductCommand(['status' => ProductStatus::Draft->value], $product->getKey()));

        $this->logProduct($request, $updated, 'product_unpublished', 'Product unpublished by staff');

        return response()->json(['message' => 'Product unpublished.', 'data' => $this->product($updated->refresh()->load(['company:id,legal_name,trade_name', 'species:id,common_name']))]);
    }

    private function requireProductPermission(Request $request, Product $product): void
    {
        if (AgentPrincipal::isAgentSource($product->source)) {
            $this->requirePermission($request, 'products.manage', 'agent-submissions.moderate');

            return;
        }

        $this->requirePermission($request, 'products.manage');
    }

    private function logProduct(Request $request, Product $product, string $event, string $description): void
    {
        activity('moderation')->performedOn($product)->causedBy($request->user())
            ->event($event)
            ->withProperties(['status' => $product->status->value])
            ->log($description);
    }

    /* ------------------------------------------------------- presenters */

    /** @return array<string, mixed> */
    private function product(Product $p): array
    {
        return [
            'id' => $p->getKey(),
            'name' => $p->name,
            'company_id' => $p->company_id,
            'company' => $p->company?->legal_name,
            'species' => $p->species?->common_name,
            'product_type' => $p->product_type?->value,
            'status' => $p->status->value,
            'needs_review' => (bool) $p->needs_review,
            'source' => $p->source,
            'created_at' => $p->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function inquiry(CompanyInquiry $i): array
    {
        return [
            'id' => $i->getKey(),
            'company_id' => $i->company_id,
            'company' => $i->company?->legal_name,
            'buyer_name' => $i->name,
            'buyer_email' => $i->email,
            'message' => mb_substr((string) $i->message, 0, 300),
            'email_verified' => $i->email_verified_at !== null,
            'status' => $i->status->value,
            'created_at' => $i->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function rfq(Rfq $r): array
    {
        return [
            'id' => $r->getKey(),
            'reference_code' => $r->reference_code,
            'buyer_name' => $r->buyer_name,
            'buyer_company' => $r->buyer_company,
            'buyer_country_code' => $r->buyer_country_code,
            'type' => $r->type?->value,
            'requested' => $r->items->map(fn ($i) => $i->label())->join('; '),
            'status' => $r->status->value,
            'spam_score' => (int) $r->spam_score,
            'is_spam' => (bool) $r->is_spam,
            'email_verified' => $r->email_verified_at !== null,
            'created_at' => $r->created_at?->toIso8601String(),
        ];
    }
}

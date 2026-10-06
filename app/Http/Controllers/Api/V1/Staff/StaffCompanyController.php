<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Staff;

use App\Actions\Company\RequestCompanySuspension;
use App\Enums\CompanyStatus;
use App\Http\Requests\Api\V1\Staff\StaffReasonRequest;
use App\Models\Company;
use App\Models\CompanySuspensionRequest;
use App\Services\CompanyStatusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Staff company moderation for the mobile app — the API twin of the
 * Companies admin table's Manage actions (CompaniesTable::statusActions()).
 * Every transition goes through CompanyStatusService (the single mutation
 * point for companies.status; it activity-logs with the staff actor) and is
 * offered only from the same source states the Filament action is visible
 * for. Suspension keeps the two-person control: POST suspend only RECORDS a
 * pending CompanySuspensionRequest (a different staff member approves it in
 * the admin), exactly like the Filament "Request suspension" action.
 *
 * Permissions: list/show `companies.view`; approve/reject/return-to-draft
 * `companies.manage`; suspend/reinstate `companies.suspend`.
 */
class StaffCompanyController extends StaffAdminController
{
    public function __construct(private readonly CompanyStatusService $statuses) {}

    public function index(Request $request): JsonResponse
    {
        $this->requirePermission($request, 'companies.view');

        $request->validate([
            'status' => ['nullable', Rule::enum(CompanyStatus::class)],
            'per_page' => ['nullable', 'integer', 'min:1'],
        ]);

        $page = Company::query()
            ->withCount('products')
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate($this->perPage($request));

        return $this->paginated($page, fn (Company $c): array => $this->summary($c));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $this->requirePermission($request, 'companies.view');

        $company = Company::query()
            ->withCount('products')
            ->with(['documents.documentType', 'activeBadges', 'verification'])
            ->findOrFail($id);

        return response()->json(['data' => $this->detail($company)]);
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        $this->requirePermission($request, 'companies.manage');
        $company = Company::query()->findOrFail($id);
        $this->requireStatus($company, [CompanyStatus::Pending], 'approve');

        $this->transition(fn () => $this->statuses->approve($company, $request->user()));

        return $this->respond($company, 'Company approved.');
    }

    public function reject(StaffReasonRequest $request, int $id): JsonResponse
    {
        $this->requirePermission($request, 'companies.manage');
        $company = Company::query()->findOrFail($id);
        $this->requireStatus($company, [CompanyStatus::Pending], 'reject');

        $this->transition(fn () => $this->statuses->reject($company, $request->validated('reason'), $request->user()));

        return $this->respond($company, 'Company rejected.');
    }

    public function returnToDraft(StaffReasonRequest $request, int $id): JsonResponse
    {
        $this->requirePermission($request, 'companies.manage');
        $company = Company::query()->findOrFail($id);
        $this->requireStatus($company, [CompanyStatus::Pending], 'return to draft');

        $this->transition(fn () => $this->statuses->returnToDraft($company, $request->validated('reason'), $request->user()));

        return $this->respond($company, 'Company returned to draft.');
    }

    /**
     * Records a pending suspension request (two-person control); the company
     * stays verified until a DIFFERENT staff member approves it. 202 Accepted.
     */
    public function suspend(StaffReasonRequest $request, int $id): JsonResponse
    {
        $this->requirePermission($request, 'companies.suspend');
        $company = Company::query()->findOrFail($id);
        $this->requireStatus($company, [CompanyStatus::Verified], 'suspend');

        if (CompanySuspensionRequest::query()->where('company_id', $company->getKey())->where('status', 'pending')->exists()) {
            throw $this->invalidTransition('A suspension request for this company is already awaiting approval.');
        }

        $suspension = app(RequestCompanySuspension::class)->execute($company, $request->validated('reason'), $request->user());

        activity('company-status')->performedOn($company)->causedBy($request->user())
            ->event('suspension_requested')
            ->withProperties(['suspension_request_id' => $suspension->getKey(), 'reason' => $request->validated('reason')])
            ->log('Company suspension requested');

        return response()->json([
            'message' => 'Suspension requested. A different staff member must approve it before the company is suspended.',
            'data' => $this->detail($company->refresh()->loadCount('products')->load(['documents.documentType', 'activeBadges', 'verification'])),
            'suspension_request' => ['id' => $suspension->getKey(), 'status' => $suspension->status],
        ], 202);
    }

    /** Suspended -> verified. Reuses the same reason requirement as the admin action. */
    public function reinstate(StaffReasonRequest $request, int $id): JsonResponse
    {
        $this->requirePermission($request, 'companies.suspend');
        $company = Company::query()->findOrFail($id);
        $this->requireStatus($company, [CompanyStatus::Suspended], 'reinstate');

        $this->transition(fn () => $this->statuses->reinstate($company, $request->validated('reason'), $request->user()));

        return $this->respond($company, 'Company reinstated.');
    }

    /** @param  list<CompanyStatus>  $allowed */
    private function requireStatus(Company $company, array $allowed, string $action): void
    {
        if (! in_array($company->status, $allowed, true)) {
            throw $this->invalidTransition("Cannot {$action} a company that is {$company->status->value}.");
        }
    }

    private function respond(Company $company, string $message): JsonResponse
    {
        $company = $company->refresh()->loadCount('products')->load(['documents.documentType', 'activeBadges', 'verification']);

        return response()->json(['message' => $message, 'data' => $this->detail($company)]);
    }

    /** @return array<string, mixed> */
    private function summary(Company $c): array
    {
        return [
            'id' => $c->getKey(),
            'legal_name' => $c->legal_name,
            'trade_name' => $c->trade_name,
            'status' => $c->status->value,
            'region' => $c->region,
            'needs_review' => (bool) $c->needs_review,
            'source' => $c->source,
            'products_count' => (int) $c->products_count,
            'created_at' => $c->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function detail(Company $c): array
    {
        return $this->summary($c) + [
            'slug' => $c->slug,
            'verified_at' => $c->verified_at?->toIso8601String(),
            'verification_stage' => $c->verification?->stage?->value,
            'documents' => $c->documents->map(fn ($d): array => [
                'id' => $d->getKey(),
                'type' => $d->documentType?->name,
                'status' => $d->status->value,
                'expiry' => $d->expiry_date?->toDateString(),
            ])->values(),
            'badges' => $c->activeBadges->map(fn ($b): array => [
                'type' => $b->badge_type->value,
                'valid_until' => $b->valid_until?->toDateString(),
            ])->values(),
        ];
    }
}

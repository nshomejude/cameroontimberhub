<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Staff;

use App\Enums\ReportableKind;
use App\Enums\ReportReason;
use App\Enums\ReportStatus;
use App\Models\ContentReport;
use App\Services\ContentReportModerationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Staff moderation queue for user reports — the API twin of the admin
 * ContentReport resource. Every decision goes through
 * ContentReportModerationService (one implementation, activity-logged with the
 * staff actor). Permission `inquiries.review`, checked before any validation.
 * A report that is no longer open is 422 `invalid_transition`.
 */
class StaffContentReportController extends StaffAdminController
{
    public function __construct(private readonly ContentReportModerationService $reports) {}

    public function index(Request $request): JsonResponse
    {
        $this->requirePermission($request, 'inquiries.review');

        $request->validate([
            'status' => ['nullable', Rule::enum(ReportStatus::class)],
            'reason' => ['nullable', Rule::enum(ReportReason::class)],
            'kind' => ['nullable', Rule::enum(ReportableKind::class)],
            'per_page' => ['nullable', 'integer', 'min:1'],
        ]);

        $page = ContentReport::query()
            ->with(['reporter:id,name', 'reportedUser:id,name'])
            ->when($request->query('status'), fn ($q, $v) => $q->where('status', $v))
            ->when($request->query('reason'), fn ($q, $v) => $q->where('reason', $v))
            ->when($request->query('kind'), fn ($q, $v) => $q->where('reportable_type', $v))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate($this->perPage($request));

        return $this->paginated($page, fn (ContentReport $r): array => $this->row($r));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $this->requirePermission($request, 'inquiries.review');
        $report = ContentReport::query()->with(['reporter:id,name', 'reportedUser:id,name', 'reviewer:id,name'])->findOrFail($id);

        return response()->json(['data' => $this->detail($report)]);
    }

    public function dismiss(Request $request, int $id): JsonResponse
    {
        $this->requirePermission($request, 'inquiries.review');
        $data = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);
        $report = ContentReport::query()->findOrFail($id);

        $report = $this->transition(fn () => $this->reports->dismiss($report, $request->user(), $data['note'] ?? null));

        return response()->json(['message' => 'Report dismissed.', 'data' => $this->detail($report->load(['reporter:id,name', 'reportedUser:id,name', 'reviewer:id,name']))]);
    }

    public function action(Request $request, int $id): JsonResponse
    {
        $this->requirePermission($request, 'inquiries.review');
        $resolution = $request->input('resolution');
        $noteRequired = in_array($resolution, ['other', 'warn_user'], true);

        $data = $request->validate([
            'resolution' => ['required', Rule::in(array_keys(ContentReportModerationService::ACTION_MAP))],
            'note' => [$noteRequired ? 'required' : 'nullable', 'string', 'min:10', 'max:1000'],
        ]);
        $report = ContentReport::query()->findOrFail($id);

        $report = $this->transition(fn () => $this->reports->act($report, $request->user(), $data['resolution'], $data['note'] ?? null));

        return response()->json(['message' => 'Report updated.', 'data' => $this->detail($report->load(['reporter:id,name', 'reportedUser:id,name', 'reviewer:id,name']))]);
    }

    /** @return array<string, mixed> */
    private function row(ContentReport $r): array
    {
        return [
            'id' => $r->getKey(),
            'kind' => $r->reportable_type->value,
            'reportable_id' => (int) $r->reportable_id,
            'reason' => $r->reason->value,
            'status' => $r->status->value,
            'reporter' => $r->reporter?->name,
            'reported_user_id' => $r->reported_user_id,
            'reported_user' => $r->reportedUser?->name,
            'created_at' => $r->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function detail(ContentReport $r): array
    {
        $content = $this->reports->content($r);

        return $this->row($r) + [
            'note' => $r->note,
            'content' => ['source' => $content['source'], 'fields' => (object) $content['fields']],
            'other_open_reports_about_user' => $this->reports->otherOpenReportsAboutUser($r),
            'reviewed_by' => $r->reviewer?->name,
            'reviewed_at' => $r->reviewed_at?->toIso8601String(),
            'resolution' => $r->resolution,
            'resolution_note' => $r->resolution_note,
        ];
    }
}

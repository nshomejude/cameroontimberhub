<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ReportableKind;
use App\Enums\ReportReason;
use App\Http\Controllers\Controller;
use App\Services\ContentReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ContentReportController extends Controller
{
    public function reasons(): JsonResponse
    {
        return response()->json(['data' => collect(ReportReason::cases())->map(fn (ReportReason $r) => [
            'key' => $r->value,
            'label' => __('safety.reasons.'.$r->value),
        ])->all()]);
    }

    public function store(Request $request, ContentReportService $service): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', 'string', Rule::enum(ReportableKind::class)],
            'id' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', Rule::enum(ReportReason::class)],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        $report = $service->report(
            $request->user(),
            ReportableKind::from($data['type']),
            (int) $data['id'],
            ReportReason::from($data['reason']),
            $data['note'] ?? null,
        );

        return response()->json(
            ['data' => ['id' => $report->getKey(), 'status' => $report->status->value]],
            $report->wasRecentlyCreated ? 201 : 200,
        );
    }
}

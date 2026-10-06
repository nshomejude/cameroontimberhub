<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Staff;

use App\Domain\Identity\Queries\ListPendingVerificationsQuery;
use App\Enums\DisputeStatus;
use App\Enums\ReportStatus;
use App\Models\CompanyDocument;
use App\Models\ContentReport;
use App\Models\Dispute;
use App\Models\Rfq;
use App\Models\SupportTicket;
use App\Models\VerificationBadge;
use App\Support\Bus\QueryBus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/v1/staff/dashboard — the six admin work-queue counters.
 *
 * Each count is computed with the query the admin surface uses and is
 * returned ONLY if the caller holds the permission that gates it; otherwise
 * the value is `null` (distinct from a real 0):
 *
 *   pending_verifications  companies.view   ListPendingVerificationsQuery (PendingVerificationsWidget)
 *   pending_documents      documents.review CompanyDocument::pending() (CompanyDocumentsTable default filter)
 *   open_tickets           support.manage   status = open (SupportTicketResource nav badge)
 *   open_disputes          disputes.manage  every status except resolved/closed (no admin widget exists)
 *   expiring_badges        companies.view   ExpiringBadgesWidget query (active, valid_until within 30 days)
 *   rfqs_to_triage         rfqs.triage      verified RFQs with status new (PlatformOverview stat)
 *   open_reports           inquiries.review user reports with status open (ContentReportResource default filter)
 */
class StaffDashboardController extends StaffAdminController
{
    public function __invoke(Request $request, QueryBus $queries): JsonResponse
    {
        $user = $request->user();
        $when = fn (string $permission, \Closure $count): ?int => $user->can($permission) ? (int) $count() : null;

        return response()->json(['data' => [
            'pending_verifications' => $when('companies.view', fn () => $queries->dispatch(new ListPendingVerificationsQuery)->toBase()->getCountForPagination()),
            'pending_documents' => $when('documents.review', fn () => CompanyDocument::query()->pending()->count()),
            'open_tickets' => $when('support.manage', fn () => SupportTicket::query()->where('status', 'open')->count()),
            'open_disputes' => $when('disputes.manage', fn () => Dispute::query()
                ->whereNotIn('status', [DisputeStatus::Resolved->value, DisputeStatus::Closed->value])->count()),
            'expiring_badges' => $when('companies.view', fn () => VerificationBadge::query()->expiringSoon()->count()),
            'rfqs_to_triage' => $when('rfqs.triage', fn () => Rfq::verified()->where('status', 'new')->count()),
            'open_reports' => $when('inquiries.review', fn () => ContentReport::query()->where('status', ReportStatus::Open->value)->count()),
        ]]);
    }
}

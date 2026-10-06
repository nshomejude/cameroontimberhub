<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\TradeAssuranceMilestoneStatus;
use App\Exceptions\Api\ApiException;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\TradeAssuranceMilestone;
use App\Services\SupplierApiScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Seller side of Trade Assurance milestones (blueprint §28; coordination
 * only, never escrow). The order is resolved through SupplierApiScope, so an
 * order of another company 404s. The seller may only move a milestone
 * `pending -> in_progress` (the same gate the exporter panel's "Mark in
 * progress" action uses); the buyer confirms it afterwards. Any other
 * transition is 422 `milestone_invalid_transition`.
 */
class SupplierMilestoneController extends Controller
{
    public function __construct(private readonly SupplierApiScope $scope) {}

    public function index(Request $request, string $reference): JsonResponse
    {
        $order = $this->scope->order($request->user(), $reference);

        $milestones = $order->tradeAssuranceAgreement?->milestones()->orderBy('sequence')->orderBy('id')->get() ?? collect();

        return response()->json(['data' => $milestones->map(fn (TradeAssuranceMilestone $m) => $this->payload($m, $order))->values()]);
    }

    public function start(Request $request, string $reference, int $milestone): JsonResponse
    {
        $order = $this->scope->order($request->user(), $reference);

        /** @var TradeAssuranceMilestone $record */
        $record = TradeAssuranceMilestone::query()
            ->whereHas('agreement', fn ($a) => $a->where('order_id', $order->getKey()))
            ->findOrFail($milestone);

        if ($record->status !== TradeAssuranceMilestoneStatus::Pending) {
            throw new ApiException(422, 'milestone_invalid_transition', 'Only a pending milestone can be started.');
        }

        $from = $record->status->value;
        $record->markInProgress();

        activity('trade-assurance')
            ->performedOn($record)
            ->causedBy($request->user())
            ->event('milestone_started')
            ->withProperties(['order_reference' => $order->reference_code, 'from' => $from, 'to' => $record->status->value])
            ->log('milestone_started');

        return response()->json(['data' => $this->payload($record, $order)]);
    }

    /** @return array<string, mixed> */
    private function payload(TradeAssuranceMilestone $m, Order $order): array
    {
        $base = 'supplier/orders/'.rawurlencode((string) $order->reference_code).'/milestones/'.$m->getKey();

        // Informational share of the order value (coordination only, never a payment instruction).
        $amount = $m->amount_share_percent !== null
            ? number_format((float) $order->total_amount * (float) $m->amount_share_percent / 100, 2, '.', '')
            : null;

        return [
            'id' => $m->id,
            'title' => $m->title,
            'status' => $m->status->value,
            'status_label' => $m->status->label(),
            'amount' => $amount,
            'currency' => $order->currency?->value,
            'due_at' => $m->expected_completion_date?->toDateString(),
            'confirmed_at' => $m->confirmed_at?->toIso8601String(),
            'can_start' => $m->status === TradeAssuranceMilestoneStatus::Pending,
            'actions' => $m->status === TradeAssuranceMilestoneStatus::Pending
                ? [['key' => 'start', 'label' => 'Mark in progress', 'method' => 'POST', 'path' => "{$base}/start"]]
                : [],
        ];
    }
}

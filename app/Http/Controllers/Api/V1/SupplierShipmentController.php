<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Logistics\Commands\RecordCheckpointCommand;
use App\Enums\CompanyStatus;
use App\Enums\OrderStatus;
use App\Enums\ShipmentCarrierStatus;
use App\Enums\OrganisationType;
use App\Enums\TrackingCheckpointStatus;
use App\Exceptions\Api\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\SupplierShipmentResource;
use App\Models\CheckpointUpdate;
use App\Models\Company;
use App\Models\Shipment;
use App\Services\ShipmentService;
use App\Services\SupplierApiScope;
use App\Support\Bus\CommandBus;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shipments for the operator side of an order (logistics core loop): the
 * supplier who sold it and the carrier company moving it. Visibility and
 * checkpoint-write authority both go through ShipmentService::visibleTo()
 * (member of the carrier OR of the order's supplier company); creation is
 * supplier-only via SupplierApiScope::order(), the same scoping as
 * SupplierOrderController.
 */
class SupplierShipmentController extends Controller
{
    public function __construct(
        private readonly ShipmentService $shipments,
        private readonly SupplierApiScope $scope,
        private readonly CommandBus $commandBus,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'carrier_status' => ['nullable', Rule::enum(ShipmentCarrierStatus::class)],
            'order_reference' => ['nullable', 'string', 'max:64'],
            'q' => ['nullable', 'string', 'max:64'],
        ]);

        $query = $this->shipments->visibleTo($request->user());

        // Independent of the filters and pagination below.
        $pendingCount = (clone $query)
            ->where('carrier_status', ShipmentCarrierStatus::Pending->value)
            ->count();

        // An unknown or foreign order reference simply matches nothing
        // (empty list), like every other list filter — visibleTo() already
        // limits the set to shipments the caller is carrier/supplier of.
        $page = $query
            ->when(filled($data['carrier_status'] ?? null), fn ($q) => $q->where('carrier_status', $data['carrier_status']))
            ->when(filled($data['order_reference'] ?? null), fn ($q) => $q->whereHas('order', fn ($o) => $o->where('reference_code', $data['order_reference'])))
            // `q`: case-insensitive contains match on waybill number or order
            // reference (a prefix match is a contains match too).
            ->when(filled($data['q'] ?? null), function ($q) use ($data) {
                $term = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower(trim($data['q']))).'%';
                $q->where(fn ($w) => $w->whereRaw('lower(shipments.waybill_number) like ?', [$term])
                    ->orWhereHas('order', fn ($o) => $o->whereRaw('lower(reference_code) like ?', [$term])));
            })
            ->with(['order', 'carrierCompany', 'vehicle', 'driver', 'checkpointUpdates'])
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return SupplierShipmentResource::collection($page)
            ->additional(['meta' => ['pending_count' => $pendingCount]]);
    }

    /**
     * GET supplier/carriers?q= — logistics companies a supplier can pick as a
     * shipment carrier (the same set ShipmentService::selectableCarriers()
     * accepts, minus companies an admin has shut down). Pending carriers are
     * listed too; `verified` lets the app label them.
     */
    public function carriers(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $own = $this->scope->company($request->user());

        $page = Company::query()
            ->where('type', OrganisationType::Logistics->value)
            ->whereNotIn('status', [CompanyStatus::Suspended->value, CompanyStatus::Rejected->value, CompanyStatus::Archived->value])
            ->when($own !== null, fn ($q) => $q->whereKeyNot($own->getKey()))
            ->when(filled($data['q'] ?? null), function ($q) use ($data) {
                $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], mb_strtolower($data['q'])).'%';
                $q->where(fn ($w) => $w->whereRaw('lower(legal_name) like ?', [$term])
                    ->orWhereRaw('lower(trade_name) like ?', [$term])
                    ->orWhereRaw('lower(city) like ?', [$term]));
            })
            ->orderByRaw("CASE WHEN status = 'verified' THEN 0 ELSE 1 END")
            ->orderBy('legal_name')
            ->paginate(20, ['id', 'legal_name', 'trade_name', 'city', 'region', 'status']);

        return response()->json([
            'data' => $page->getCollection()->map(fn (Company $c) => [
                'id' => $c->getKey(),
                'name' => $c->name,
                'city' => $c->city,
                'region' => $c->region,
                'verified' => $c->status === CompanyStatus::Verified,
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function show(Request $request, int $shipment): SupplierShipmentResource
    {
        return new SupplierShipmentResource($this->find($request, $shipment)->load([
            'order', 'carrierCompany', 'vehicle', 'driver',
            'checkpointUpdates' => fn ($q) => $q->orderBy('occurred_at')->orderBy('id'),
        ]));
    }

    /** POST supplier/orders/{reference}/shipments — create a shipment + waybill. */
    public function storeForOrder(Request $request, string $reference): JsonResponse
    {
        $order = $this->scope->order($request->user(), $reference);

        if (in_array($order->status, [OrderStatus::Delivered, OrderStatus::Completed, OrderStatus::Cancelled], true)) {
            throw new ApiException(422, 'order_not_shippable', __('logistics.errors.order_not_shippable'));
        }

        $data = $request->validate([
            'vehicle_id' => ['nullable', 'integer'],
            'driver_id' => ['nullable', 'integer'],
            'carrier_company_id' => ['nullable', 'integer'],
            'mode' => ['sometimes', Rule::in(ShipmentService::modes())],
            'origin' => ['nullable', 'string', 'max:200'],
            'destination' => ['nullable', 'string', 'max:200'],
        ]);

        $shipment = $this->shipments->createFromOrder($order, $data);

        return (new SupplierShipmentResource($shipment->load(['order', 'carrierCompany', 'vehicle', 'driver'])))
            ->response()->setStatusCode(201);
    }

    /**
     * PATCH supplier/shipments/{id} — assign/replace vehicle, driver, carrier
     * and edit origin/destination (e.g. on the bare shipment auto-created
     * when the order was marked shipped). Supplier side only: a member of the
     * order's supplier company. A carrier member who can see the shipment
     * gets 403 `not_shipment_supplier`; anyone else 404. Same selection rules
     * as creation (ShipmentService::updateAssignment()).
     */
    public function update(Request $request, int $shipment): SupplierShipmentResource
    {
        $record = $this->find($request, $shipment);
        $companyIds = $request->user()->companies()->pluck('companies.id')->all();

        if (! in_array($record->order?->company_id, $companyIds, true)) {
            throw new ApiException(403, 'not_shipment_supplier', __('logistics.errors.shipment_supplier_only'));
        }

        $data = $request->validate([
            'vehicle_id' => ['sometimes', 'nullable', 'integer'],
            'driver_id' => ['sometimes', 'nullable', 'integer'],
            'carrier_company_id' => ['sometimes', 'nullable', 'integer'],
            'mode' => ['sometimes', Rule::in(ShipmentService::modes())],
            'origin' => ['sometimes', 'nullable', 'string', 'max:200'],
            'destination' => ['sometimes', 'nullable', 'string', 'max:200'],
        ]);

        $this->shipments->updateAssignment($record, $data);

        return new SupplierShipmentResource($record->refresh()->load(['order', 'carrierCompany', 'vehicle', 'driver']));
    }

    /**
     * POST supplier/shipments/{id}/checkpoints — offline-replay safe: a
     * repeated `client_event_id` returns the originally created checkpoint
     * (200) instead of creating a duplicate (201).
     */
    public function storeCheckpoint(Request $request, int $shipment): JsonResponse
    {
        $record = $this->find($request, $shipment);

        // A carrier member can see a pending booking (to answer it) but may
        // only record checkpoints once it is assigned/accepted.
        if (! $this->shipments->canRecordCheckpoints($request->user(), $record)) {
            throw new ApiException(403, 'carrier_booking_not_active', __('logistics.errors.booking_not_active'));
        }

        $data = $request->validate([
            'status' => ['required', Rule::enum(TrackingCheckpointStatus::class)],
            'location' => ['nullable', 'string', 'max:255'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'occurred_at' => ['nullable', 'date'],
            'client_event_id' => ['nullable', 'string', 'max:100'],
            // Optional proof photo (multipart). Stored on the private local
            // disk: `photo_path` is never disclosed, only `has_photo`.
            'photo' => ['nullable', 'image', 'max:5120'],
        ]);
        unset($data['photo']);

        if (($existing = $this->replayed($record, $data['client_event_id'] ?? null)) !== null) {
            return response()->json(['data' => SupplierShipmentResource::checkpoint($existing), 'replayed' => true], 200);
        }

        $photoPath = $request->hasFile('photo')
            ? $request->file('photo')->store('checkpoint-photos/'.$record->getKey(), 'local')
            : null;

        try {
            $checkpoint = $this->commandBus->dispatch(new RecordCheckpointCommand($record, [
                ...$data,
                'photo_path' => $photoPath,
                'recorded_by' => $request->user()->getKey(),
            ]));
        } catch (UniqueConstraintViolationException $e) {
            // Concurrent replay of the same client_event_id lost the race.
            $existing = $this->replayed($record, $data['client_event_id'] ?? null);
            if ($existing === null) {
                throw $e;
            }

            return response()->json(['data' => SupplierShipmentResource::checkpoint($existing), 'replayed' => true], 200);
        }

        $this->shipments->notifyCheckpointRecorded($record, $checkpoint, $request->user());

        return response()->json(['data' => SupplierShipmentResource::checkpoint($checkpoint), 'replayed' => false], 201);
    }

    /** POST supplier/shipments/{id}/accept — carrier member accepts a pending booking request. */
    public function accept(Request $request, int $shipment): SupplierShipmentResource
    {
        $record = $this->findForCarrier($request, $shipment);

        $this->answerBooking(fn () => $this->shipments->acceptBooking($record, $request->user()));

        return new SupplierShipmentResource($record->refresh()->load(['order', 'carrierCompany', 'vehicle', 'driver']));
    }

    /**
     * POST supplier/shipments/{id}/decline — carrier member declines a
     * pending booking request (optional `reason`). The carrier and its
     * vehicle/driver are cleared, so the response is the last view the
     * carrier gets of this shipment.
     */
    public function decline(Request $request, int $shipment): SupplierShipmentResource
    {
        $record = $this->findForCarrier($request, $shipment);

        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        $this->answerBooking(fn () => $this->shipments->declineBooking($record, $request->user(), $data['reason'] ?? null));

        return new SupplierShipmentResource($record->refresh()->load(['order', 'carrierCompany', 'vehicle', 'driver']));
    }

    /**
     * GET supplier/shipments/{id}/checkpoints/{checkpoint}/photo — streams
     * the proof photo (private disk) to anyone who can see the shipment.
     */
    public function checkpointPhoto(Request $request, int $shipment, int $checkpoint): Response
    {
        return $this->shipments->photoResponse($this->find($request, $shipment), $checkpoint);
    }

    private function answerBooking(callable $callback): void
    {
        try {
            $callback();
        } catch (DomainException $e) {
            throw new ApiException(409, 'booking_not_pending', $e->getMessage());
        }
    }

    /** Visible shipment the user answers for as carrier (403 `not_shipment_carrier` otherwise). */
    private function findForCarrier(Request $request, int $id): Shipment
    {
        $record = $this->find($request, $id);

        if (! $this->shipments->isCarrierMember($request->user(), $record) || $this->shipments->isSupplierMember($request->user(), $record)) {
            throw new ApiException(403, 'not_shipment_carrier', __('logistics.errors.carrier_only'));
        }

        return $record;
    }

    private function replayed(Shipment $shipment, ?string $clientEventId): ?CheckpointUpdate
    {
        if ($clientEventId === null || $clientEventId === '') {
            return null;
        }

        return CheckpointUpdate::forTrackable($shipment)->where('client_event_id', $clientEventId)->first();
    }

    private function find(Request $request, int $id): Shipment
    {
        return $this->shipments->visibleTo($request->user())->whereKey($id)->firstOrFail();
    }
}

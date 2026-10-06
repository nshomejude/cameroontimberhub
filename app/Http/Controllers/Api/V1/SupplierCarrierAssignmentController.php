<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\Api\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\SupplierShipmentResource;
use App\Services\ShipmentService;
use DomainException;
use Illuminate\Http\Request;

/**
 * PATCH supplier/shipments/{id}/carrier-assignment {vehicle_id, driver_id}
 *
 * The carrier-side counterpart of the supplier's `PATCH supplier/shipments/{id}`:
 * once a carrier company has accepted a booking (carrier_status=accepted), one
 * of its members picks which of the carrier's OWN active vehicles and drivers
 * will move the load. Visibility goes through ShipmentService::visibleTo()
 * (404 for anyone else); a supplier member who is not the carrier gets 403
 * `not_shipment_carrier`; a booking that is not accepted yet is 422
 * `booking_not_accepted`; a foreign/inactive vehicle or driver is a field 422.
 */
class SupplierCarrierAssignmentController extends Controller
{
    public function __construct(private readonly ShipmentService $shipments) {}

    public function update(Request $request, int $shipment): SupplierShipmentResource
    {
        $user = $request->user();
        $record = $this->shipments->visibleTo($user)->whereKey($shipment)->firstOrFail();

        if (! $this->shipments->isCarrierMember($user, $record)) {
            throw new ApiException(403, 'not_shipment_carrier', __('logistics.errors.carrier_only'));
        }

        $data = $request->validate([
            'vehicle_id' => ['required', 'integer'],
            'driver_id' => ['required', 'integer'],
        ]);

        try {
            $this->shipments->assignCarrierFleet($record, (int) $data['vehicle_id'], (int) $data['driver_id']);
        } catch (DomainException $e) {
            throw new ApiException(422, 'booking_not_accepted', $e->getMessage());
        }

        return new SupplierShipmentResource($record->refresh()->load(['order', 'carrierCompany', 'vehicle', 'driver']));
    }
}

<?php

use App\Enums\OrganisationType;
use App\Models\Company;
use App\Models\Driver;
use App\Models\Shipment;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\ShipmentService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

require_once __DIR__.'/SellerParityHelpers.php';

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Mail::fake();
});

/** @return array{0: Company, 1: User} */
function parityCarrier(): array
{
    $carrier = Company::factory()->create(['type' => OrganisationType::Logistics]);
    $user = User::factory()->create();
    $carrier->users()->attach($user, ['role' => 'owner', 'is_primary' => true]);

    return [$carrier, $user];
}

function parityBooking($order, Company $carrier, string $mode = 'request', ?string $acceptAs = null): Shipment
{
    $shipment = app(ShipmentService::class)->createFromOrder($order, ['carrier_company_id' => $carrier->id, 'mode' => $mode]);
    if ($acceptAs === 'accepted') {
        $shipment->forceFill(['carrier_status' => 'accepted'])->save();
    }

    return $shipment->refresh();
}

/* ------------------------------------------------- BC5 carrier-assignment */

it('requires a token for carrier-assignment', function () {
    $this->patchJson('/api/v1/supplier/shipments/1/carrier-assignment', [])->assertUnauthorized();
});

it('refuses a user with no company (wrong side) with 403', function () {
    $buyer = User::factory()->create();

    $this->patchJson('/api/v1/supplier/shipments/1/carrier-assignment', ['vehicle_id' => 1, 'driver_id' => 1], sellerAs($buyer))
        ->assertForbidden();
});

it('lets the booked carrier assign its own active vehicle and driver once the booking is accepted', function () {
    ['order' => $order] = sellerParityOrder();
    [$carrier, $carrierUser] = parityCarrier();
    $shipment = parityBooking($order, $carrier, 'request', 'accepted');
    $vehicle = Vehicle::factory()->create(['company_id' => $carrier->id, 'is_active' => true]);
    $driver = Driver::factory()->create(['company_id' => $carrier->id, 'is_active' => true]);

    $this->patchJson("/api/v1/supplier/shipments/{$shipment->id}/carrier-assignment", [
        'vehicle_id' => $vehicle->id, 'driver_id' => $driver->id,
    ], sellerAs($carrierUser))
        ->assertOk()
        ->assertJsonPath('data.id', $shipment->id)
        ->assertJsonPath('data.vehicle.id', $vehicle->id)
        ->assertJsonPath('data.driver.id', $driver->id)
        ->assertJsonPath('data.carrier_status', 'accepted');

    expect($shipment->refresh()->vehicle_id)->toBe($vehicle->id)->and($shipment->driver_id)->toBe($driver->id);
});

it('403s the order supplier (not the carrier) with not_shipment_carrier', function () {
    ['order' => $order, 'seller' => $seller, 'company' => $company] = sellerParityOrder();
    [$carrier] = parityCarrier();
    $shipment = parityBooking($order, $carrier, 'request', 'accepted');
    $vehicle = Vehicle::factory()->create(['company_id' => $carrier->id]);
    $driver = Driver::factory()->create(['company_id' => $carrier->id]);

    $this->patchJson("/api/v1/supplier/shipments/{$shipment->id}/carrier-assignment", [
        'vehicle_id' => $vehicle->id, 'driver_id' => $driver->id,
    ], sellerAs($seller))
        ->assertForbidden()
        ->assertJsonPath('error.code', 'not_shipment_carrier');

    expect($shipment->refresh()->vehicle_id)->toBeNull();
});

it('404s a shipment of another company', function () {
    ['order' => $order] = sellerParityOrder();
    [$carrier] = parityCarrier();
    $shipment = parityBooking($order, $carrier, 'request', 'accepted');
    [, $other] = parityCarrier();

    $this->patchJson("/api/v1/supplier/shipments/{$shipment->id}/carrier-assignment", ['vehicle_id' => 1, 'driver_id' => 1], sellerAs($other))
        ->assertNotFound();
});

it('422s with booking_not_accepted while the booking is pending or only assigned', function (string $mode) {
    ['order' => $order] = sellerParityOrder();
    [$carrier, $carrierUser] = parityCarrier();
    $shipment = parityBooking($order, $carrier, $mode);
    $vehicle = Vehicle::factory()->create(['company_id' => $carrier->id]);
    $driver = Driver::factory()->create(['company_id' => $carrier->id]);

    $this->patchJson("/api/v1/supplier/shipments/{$shipment->id}/carrier-assignment", [
        'vehicle_id' => $vehicle->id, 'driver_id' => $driver->id,
    ], sellerAs($carrierUser))
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'booking_not_accepted');

    expect($shipment->refresh()->vehicle_id)->toBeNull();
})->with(['request', 'assign']);

it('422s on missing fields with the error envelope', function () {
    ['order' => $order] = sellerParityOrder();
    [$carrier, $carrierUser] = parityCarrier();
    $shipment = parityBooking($order, $carrier, 'request', 'accepted');

    $this->patchJson("/api/v1/supplier/shipments/{$shipment->id}/carrier-assignment", [], sellerAs($carrierUser))
        ->assertStatus(422)
        ->assertJsonStructure(['error' => ['code', 'message', 'request_id', 'details' => ['vehicle_id', 'driver_id']]]);
});

it('rejects a foreign or inactive vehicle/driver', function () {
    ['order' => $order, 'company' => $supplierCompany] = sellerParityOrder();
    [$carrier, $carrierUser] = parityCarrier();
    [$otherCarrier] = parityCarrier();
    $shipment = parityBooking($order, $carrier, 'request', 'accepted');

    $foreignVehicle = Vehicle::factory()->create(['company_id' => $otherCarrier->id, 'is_active' => true]);
    $supplierDriver = Driver::factory()->create(['company_id' => $supplierCompany->id, 'is_active' => true]);

    $this->patchJson("/api/v1/supplier/shipments/{$shipment->id}/carrier-assignment", [
        'vehicle_id' => $foreignVehicle->id, 'driver_id' => $supplierDriver->id,
    ], sellerAs($carrierUser))
        ->assertStatus(422)
        ->assertJsonStructure(['error' => ['details' => ['vehicle_id', 'driver_id']]]);

    $inactiveVehicle = Vehicle::factory()->create(['company_id' => $carrier->id, 'is_active' => false]);
    $inactiveDriver = Driver::factory()->create(['company_id' => $carrier->id, 'is_active' => false]);

    $this->patchJson("/api/v1/supplier/shipments/{$shipment->id}/carrier-assignment", [
        'vehicle_id' => $inactiveVehicle->id, 'driver_id' => $inactiveDriver->id,
    ], sellerAs($carrierUser))
        ->assertStatus(422)
        ->assertJsonStructure(['error' => ['details' => ['vehicle_id', 'driver_id']]]);

    expect($shipment->refresh()->vehicle_id)->toBeNull()->and($shipment->driver_id)->toBeNull();
});

/* ---------------------------------------------------------- BC11 search */

it('searches shipments by waybill (case-insensitive, contains) and order reference', function () {
    ['order' => $order, 'seller' => $seller] = sellerParityOrder();
    $a = app(ShipmentService::class)->createFromOrder($order, ['waybill_number' => 'WB-ALPHA12345']);
    $b = app(ShipmentService::class)->createFromOrder($order, ['waybill_number' => 'WB-BRAVO67890']);

    $ids = fn (array $query) => collect($this->getJson('/api/v1/supplier/shipments?'.http_build_query($query), sellerAs($seller))
        ->assertOk()->json('data'))->pluck('id')->sort()->values()->all();

    expect($ids(['q' => 'wb-alpha']))->toBe([$a->id]);        // prefix, lower case
    expect($ids(['q' => 'bravo6']))->toBe([$b->id]);          // contains
    expect($ids(['q' => strtolower($order->reference_code)]))->toBe([$a->id, $b->id]);
    expect($ids(['q' => 'zzz-nothing']))->toBe([]);
    expect($ids(['q' => '%']))->toBe([]);                     // wildcard is literal
});

it('combines q with carrier_status/order_reference and stays scoped to visible shipments', function () {
    ['order' => $order, 'seller' => $seller] = sellerParityOrder();
    [$carrier] = parityCarrier();
    $pending = app(ShipmentService::class)->createFromOrder($order, ['waybill_number' => 'WB-COMBO-1', 'carrier_company_id' => $carrier->id, 'mode' => 'request']);
    app(ShipmentService::class)->createFromOrder($order, ['waybill_number' => 'WB-COMBO-2']);

    // Someone else's shipment with a matching waybill is never listed.
    ['order' => $foreignOrder] = sellerParityOrder();
    app(ShipmentService::class)->createFromOrder($foreignOrder, ['waybill_number' => 'WB-COMBO-3']);

    $res = fn (string $qs) => collect($this->getJson('/api/v1/supplier/shipments?'.$qs, sellerAs($seller))->assertOk()->json('data'))->pluck('id')->all();

    expect($res('q=combo'))->toHaveCount(2);
    expect($res('q=combo&carrier_status=pending'))->toBe([$pending->id]);
    expect($res('q=combo&order_reference='.$order->reference_code))->toHaveCount(2);
    expect($res('q=combo-3'))->toBe([]);
});

it('keeps the shipment search query count bounded', function () {
    ['order' => $order, 'seller' => $seller] = sellerParityOrder();
    $count = function () use ($seller) {
        $headers = sellerAs($seller);
        DB::flushQueryLog();
        DB::enableQueryLog();
        test()->getJson('/api/v1/supplier/shipments?q=wb', $headers)->assertOk();

        return count(DB::getQueryLog());
    };

    foreach (range(1, 2) as $i) {
        app(ShipmentService::class)->createFromOrder($order, ['waybill_number' => "WB-N{$i}"]);
    }
    $small = $count();
    foreach (range(3, 8) as $i) {
        app(ShipmentService::class)->createFromOrder($order, ['waybill_number' => "WB-N{$i}"]);
    }

    expect($count())->toBe($small);
});

it('validates q length', function () {
    ['seller' => $seller] = sellerParityOrder();

    $this->getJson('/api/v1/supplier/shipments?q='.str_repeat('a', 65), sellerAs($seller))->assertStatus(422);
});

it('exposes can_assign_carrier_fleet only to the accepted carrier side', function () {
    ['order' => $order, 'seller' => $seller] = sellerParityOrder();
    [$carrier, $carrierUser] = parityCarrier();
    $shipment = parityBooking($order, $carrier, 'request', 'accepted');

    $flag = fn (User $u) => test()->getJson("/api/v1/supplier/shipments/{$shipment->id}", sellerAs($u))->assertOk()->json('data.can_assign_carrier_fleet');

    expect($flag($carrierUser))->toBeTrue()
        ->and($flag($seller))->toBeFalse();

    foreach (['pending', 'declined'] as $status) {
        $shipment->forceFill(['carrier_status' => $status])->save();
        expect($flag($carrierUser))->toBeFalse("carrier with {$status} booking");
    }
});

it('lists can_assign_carrier_fleet per shipment for the carrier', function () {
    ['order' => $order] = sellerParityOrder();
    [$carrier, $carrierUser] = parityCarrier();
    parityBooking($order, $carrier, 'request', 'accepted');

    $this->getJson('/api/v1/supplier/shipments', sellerAs($carrierUser))->assertOk()
        ->assertJsonPath('data.0.can_assign_carrier_fleet', true);
});
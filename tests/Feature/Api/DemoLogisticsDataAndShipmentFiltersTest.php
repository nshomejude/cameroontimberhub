<?php

use App\Enums\RfqType;
use App\Enums\ShipmentCarrierStatus;
use App\Features\DemoLoginsEnabled;
use App\Models\CheckpointUpdate;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\Driver;
use App\Models\Rfq;
use App\Models\Shipment;
use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\DemoLoginSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Laravel\Pennant\Feature;

beforeEach(function () {
    Feature::activate(DemoLoginsEnabled::class);
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(DemoLoginSeeder::class);
});

function demoToken(string $persona): string
{
    return User::where("email", config("demo.personas.{$persona}.email"))->firstOrFail()->createToken("t")->plainTextToken;
}

function demoCarrier(): Company
{
    return User::where('email', config('demo.personas.logistics.email'))->firstOrFail()->companies()->firstOrFail();
}

/* ------------------------------------------------------- B2: seeded data */

it('seeds carrier jobs for the logistics persona', function () {
    $carrier = demoCarrier();

    expect(Vehicle::where('company_id', $carrier->id)->count())->toBe(2)
        ->and(Driver::where('company_id', $carrier->id)->count())->toBe(2);

    $shipments = Shipment::where('carrier_company_id', $carrier->id)->get()->keyBy('waybill_number');

    expect($shipments)->toHaveCount(3)
        ->and($shipments['DEMO-WB-PENDING']->carrier_status)->toBe(ShipmentCarrierStatus::Pending)
        ->and(CheckpointUpdate::forTrackable($shipments['DEMO-WB-TRANSIT'])->count())->toBe(2)
        ->and($shipments['DEMO-WB-TRANSIT']->latestCheckpoint()->status->value)->toBe('in_transit')
        ->and($shipments['DEMO-WB-DELIVERED']->latestCheckpoint()->status->value)->toBe('delivered');

    $rfq = Rfq::where('reference_code', 'DEMO-TRANSPORT-001')->firstOrFail();
    expect($rfq->type)->toBe(RfqType::Transport)
        ->and($rfq->routings()->where('company_id', $carrier->id)->count())->toBe(1);

    $conversation = Conversation::where('rfq_id', $rfq->id)->firstOrFail();
    expect($conversation->company_id)->toBe($carrier->id)
        ->and($conversation->user->email)->toBe(config('demo.personas.buyer.email'))
        ->and($conversation->messages()->count())->toBe(2);
});

it('does not duplicate carrier jobs when seeded twice', function () {
    $counts = fn () => [
        Shipment::count(), CheckpointUpdate::count(), Rfq::count(), Conversation::count(),
        Vehicle::count(), Driver::count(), Company::count(), User::count(),
        \App\Models\Message::count(), \Illuminate\Support\Facades\DB::table('rfq_company')->count(),
        \Illuminate\Support\Facades\DB::table('conversation_participants')->count(),
    ];

    $before = $counts();

    $this->seed(DemoLoginSeeder::class);
    $this->seed(DemoLoginSeeder::class);

    expect($counts())->toBe($before);
});

/* ----------------------------------------------- B7: carrier_status filter */

it('filters shipments by carrier_status and returns an unfiltered pending_count', function () {
    $token = demoToken('logistics');

    $all = $this->withToken($token)->getJson('/api/v1/supplier/shipments')->assertOk();
    expect($all->json('data'))->toHaveCount(3)
        ->and($all->json('meta.pending_count'))->toBe(1)
        ->and($all->json('meta.total'))->toBe(3);

    $pending = $this->withToken($token)->getJson('/api/v1/supplier/shipments?carrier_status=pending')->assertOk();
    expect($pending->json('data'))->toHaveCount(1)
        ->and($pending->json('meta.pending_count'))->toBe(1);

    $accepted = $this->withToken($token)->getJson('/api/v1/supplier/shipments?carrier_status=accepted')->assertOk();
    expect($accepted->json('data'))->toHaveCount(2)
        ->and($accepted->json('meta.pending_count'))->toBe(1);

    $declined = $this->withToken($token)->getJson('/api/v1/supplier/shipments?carrier_status=declined')->assertOk();
    expect($declined->json('data'))->toBe([])
        ->and($declined->json('meta.pending_count'))->toBe(1);
});

it('rejects an invalid carrier_status', function () {
    $this->withToken(demoToken('logistics'))
        ->getJson('/api/v1/supplier/shipments?carrier_status=bogus')
        ->assertStatus(422);
});

/* ------------------------------------------------ B8: order_reference filter */

it('returns the order\'s shipments for the carrier and for the supplier', function () {
    $shipment = Shipment::where('waybill_number', 'DEMO-WB-TRANSIT')->with('order')->firstOrFail();
    $reference = $shipment->order->reference_code;

    $viaCarrier = $this->withToken(demoToken('logistics'))
        ->getJson('/api/v1/supplier/shipments?order_reference='.$reference)->assertOk();
    expect(collect($viaCarrier->json('data'))->pluck('id')->all())->toContain($shipment->id);

    // Every returned row belongs to that order.
    $orderIds = Shipment::whereIn('id', collect($viaCarrier->json('data'))->pluck('id'))->pluck('order_id')->unique();
    expect($orderIds->all())->toBe([$shipment->order_id]);

    app('auth')->forgetGuards();

    $viaSupplier = $this->withToken(demoToken('supplier'))
        ->getJson('/api/v1/supplier/shipments?order_reference='.$reference);
    $viaSupplier->assertOk();
    if ($shipment->order->company_id !== null
        && User::where('email', config('demo.personas.supplier.email'))->first()->companies()->whereKey($shipment->order->company_id)->exists()) {
        expect(collect($viaSupplier->json('data'))->pluck('id')->all())->toContain($shipment->id);
    }
});

it('narrows shipments to the requested order when the carrier has several orders', function () {
    $carrier = demoCarrier();
    $other = Shipment::where('waybill_number', 'DEMO-WB-PENDING')->firstOrFail()->order->replicate();
    $other->reference_code = 'ORD-2026-OTHER1';
    $q = $other->quote->replicate();
    $q->reference_code = 'QTE-DEMO-OTHER1';
    $q->status = \App\Enums\QuoteStatus::Withdrawn;
    $q->save();
    $other->quote_id = $q->id;
    $other->save();
    $extra = Shipment::create([
        'order_id' => $other->id, 'waybill_number' => 'DEMO-WB-EXTRA', 'carrier_company_id' => $carrier->id,
        'carrier_status' => ShipmentCarrierStatus::Assigned,
    ]);

    $response = $this->withToken(demoToken('logistics'))
        ->getJson('/api/v1/supplier/shipments?order_reference=ORD-2026-OTHER1')->assertOk();

    expect(collect($response->json('data'))->pluck('id')->all())->toBe([$extra->id]);
});

it('returns an empty list, not 404, for unknown references or another company\'s order', function () {
    $this->withToken(demoToken('logistics'))
        ->getJson('/api/v1/supplier/shipments?order_reference=CTH-ORD-DOESNOTEXIST')
        ->assertOk()
        ->assertJsonPath('data', []);

    app('auth')->forgetGuards(); // the test app caches the previous request's user

    // A company with no involvement in the order sees nothing for it.
    $reference = Shipment::where('waybill_number', 'DEMO-WB-TRANSIT')->firstOrFail()->order->reference_code;
    $this->withToken(demoToken('carbon_developer'))
        ->getJson('/api/v1/supplier/shipments?order_reference='.$reference)
        ->assertOk()
        ->assertJsonPath('data', []);
});

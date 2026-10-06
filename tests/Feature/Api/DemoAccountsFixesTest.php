<?php

use App\Enums\OrganisationType;
use App\Features\DemoLoginsEnabled;
use App\Models\Capacity;
use App\Models\Company;
use App\Models\CompanyDocument;
use App\Models\Driver;
use App\Models\NotificationPreference;
use App\Models\Order;
use App\Models\Rfq;
use App\Models\Shipment;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\DemoStateReset;
use App\Services\RfqMatchingService;
use Database\Seeders\DemoLoginSeeder;
use Database\Seeders\PlanSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Laravel\Pennant\Feature;

beforeEach(function () {
    Feature::activate(DemoLoginsEnabled::class);
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(PlanSeeder::class);
    $this->seed(DemoLoginSeeder::class);
});

function demoUser(string $persona): User
{
    return User::where('email', config("demo.personas.{$persona}.email"))->firstOrFail();
}

function demoCompanyOf(string $persona): Company
{
    return demoUser($persona)->companies()->firstOrFail();
}

/* ------------------------------------------------------------------ D-1 */

it('signs the supplier persona in to a supplier-type, verified company', function () {
    $company = demoCompanyOf('supplier');

    expect($company->type)->toBe(OrganisationType::Supplier)
        ->and($company->status->value)->toBe('verified');

    $this->withToken(demoUser('supplier')->createToken('t')->plainTextToken)
        ->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.company.type', 'supplier');
});

it('repairs a manufacturer-typed flagship company without duplicating companies and leaves other personas alone', function () {
    $company = demoCompanyOf('supplier');
    $company->forceFill(['type' => OrganisationType::Manufacturer])->save();
    $manufacturerType = demoCompanyOf('manufacturer')->type;
    $companies = Company::count();
    $orders = Order::count();

    $this->seed(DemoLoginSeeder::class);

    expect(demoCompanyOf('supplier')->fresh()->type)->toBe(OrganisationType::Supplier)
        ->and(Company::count())->toBe($companies)
        ->and(Order::count())->toBe($orders)
        ->and(demoCompanyOf('manufacturer')->type)->toBe($manufacturerType);
});

/* ------------------------------------------------------------------ D-2 */

it('gives logistics a logistics-segment plan and no product.manage capability', function () {
    $company = demoCompanyOf('logistics');
    expect($company->plan->segment)->toBe('logistics');

    $me = $this->withToken(demoUser('logistics')->createToken('t')->plainTextToken)
        ->getJson('/api/v1/auth/me')->assertOk();

    expect($me->json('data.capabilities'))->not->toContain('product.manage')
        ->and($me->json('data.company.plan.segment'))->toBe('logistics');
});

it('keeps product.manage for the supplier persona', function () {
    $me = $this->withToken(demoUser('supplier')->createToken('t')->plainTextToken)
        ->getJson('/api/v1/auth/me')->assertOk();

    expect($me->json('data.capabilities'))->toContain('product.manage');
});

/* ------------------------------------------------------------------ D-3 */

function driftDemoState(): void
{
    $logistics = demoUser('logistics');
    $logistics->forceFill(['locale' => 'zh_CN'])->save();
    Vehicle::where('company_id', demoCompanyOf('logistics')->id)->update(['is_active' => false]);
    Driver::where('company_id', demoCompanyOf('logistics')->id)->update(['is_active' => false]);
    NotificationPreference::forUser($logistics)->update(['channels' => ['push' => false, 'email' => false]]);
}

it('resets locale, fleet and notification preferences on API demo login', function () {
    driftDemoState();

    $this->postJson('/api/v1/auth/demo-login/logistics')->assertOk();

    $carrier = demoCompanyOf('logistics');
    expect(demoUser('logistics')->locale)->toBe('en')
        ->and(Vehicle::where('company_id', $carrier->id)->where('is_active', false)->count())->toBe(0)
        ->and(Driver::where('company_id', $carrier->id)->where('is_active', false)->count())->toBe(0)
        ->and(NotificationPreference::forUser(demoUser('logistics'))->channels)->toBe(['push' => true, 'email' => true]);
});

it('resets demo state on web demo login', function () {
    driftDemoState();

    $this->post('/demo-login/logistics')->assertRedirect();

    expect(demoUser('logistics')->locale)->toBe('en')
        ->and(Vehicle::where('company_id', demoCompanyOf('logistics')->id)->where('is_active', false)->count())->toBe(0);
});

it('runs through demo:reset and never touches non-demo users or companies', function () {
    driftDemoState();

    $outsider = User::factory()->create(['locale' => 'fr']);
    $realCompany = Company::factory()->create();
    $outsider->companies()->attach($realCompany->id, ['role' => 'owner', 'is_primary' => true]);
    $realVehicle = Vehicle::create(['company_id' => $realCompany->id, 'registration_number' => 'REAL-1', 'type' => 'truck', 'capacity_tonnes' => 10, 'is_active' => false]);

    $this->artisan('demo:reset')->assertSuccessful();

    expect(demoUser('logistics')->fresh()->locale)->toBe('en')
        ->and($outsider->fresh()->locale)->toBe('fr')
        ->and($realVehicle->fresh()->is_active)->toBeFalse()
        ->and(app(DemoStateReset::class)->resetUser($outsider))->toBeFalse();
});

it('schedules demo:reset daily', function () {
    $events = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
        ->filter(fn ($e) => str_contains($e->command ?? '', 'demo:reset'));

    expect($events)->toHaveCount(1);
});

/* ------------------------------------------------------------------ D-4 */

it('seeds a carrier shipment with two checkpoints for the buyer\'s shipped order, idempotently', function () {
    $buyer = demoUser('buyer');
    $order = Order::where('user_id', $buyer->id)->where('status', 'shipped')->latest('id')->firstOrFail();
    $waybill = 'DEMO-WB-'.substr($order->reference_code, -5);

    $shipment = Shipment::where('waybill_number', $waybill)->firstOrFail();
    expect($shipment->order_id)->toBe($order->id)
        ->and($shipment->carrier_company_id)->toBe(demoCompanyOf('logistics')->id)
        ->and($shipment->checkpointUpdates()->count())->toBe(2);

    $count = Shipment::count();
    $this->seed(DemoLoginSeeder::class);
    expect(Shipment::count())->toBe($count)
        ->and(Shipment::where('waybill_number', $waybill)->count())->toBe(1);
});

/* ------------------------------------------------------------------ D-6 */

it('seeds supplier board RFQs, capacities and documents idempotently', function () {
    $company = demoCompanyOf('supplier');

    $count = fn () => [
        Rfq::where('source', 'seeder-supplier-board')->count(),
        Capacity::where('owner_type', Company::class)->where('owner_id', $company->id)->count(),
        CompanyDocument::where('company_id', $company->id)->count(),
        Company::count(),
    ];

    [$rfqs, $capacities, $documents] = $count();
    expect($rfqs)->toBe(3)
        ->and($capacities)->toBeGreaterThanOrEqual(3)
        ->and($documents)->toBe(3)
        ->and(CompanyDocument::where('company_id', $company->id)->where('status', 'approved')->count())->toBe(2)
        ->and(CompanyDocument::where('company_id', $company->id)->where('status', 'pending')->count())->toBe(1);

    $before = $count();
    $this->seed(DemoLoginSeeder::class);
    expect($count())->toBe($before);

    $this->withToken(demoUser('supplier')->createToken('t')->plainTextToken)
        ->getJson('/api/v1/company/documents')->assertOk()->assertJsonCount(3, 'data');
});

it('puts the seeded requests on the demo supplier\'s open requests board', function () {
    $company = demoCompanyOf('supplier')->fresh();
    $company->forceFill(['plan_id' => \App\Models\Plan::where('slug', 'free')->value('id')])->save();

    $refs = app(RfqMatchingService::class)->openRequestsFor($company->fresh())
        ->where('source', 'seeder-supplier-board')->pluck('reference_code')->all();

    expect($refs)->toHaveCount(3);
});

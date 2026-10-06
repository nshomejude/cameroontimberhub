<?php

namespace Database\Seeders;

use App\Enums\CompanyStatus;
use App\Enums\DocumentStatus;
use App\Enums\DocumentVisibility;
use App\Enums\CarbonRegistryStatus;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderStatus;
use App\Enums\OrganisationType;
use App\Enums\ProductStatus;
use App\Enums\RfqStatus;
use App\Enums\RfqType;
use App\Enums\ShipmentCarrierStatus;
use App\Enums\TrackingCheckpointStatus;
use App\Models\CheckpointUpdate;
use App\Models\CompanyDocument;
use App\Models\DocumentType;
use App\Models\Plan;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Shipment;
use App\Models\CarbonProject;
use App\Models\Capacity;
use App\Models\Company;
use App\Models\Document;
use App\Models\Driver;
use App\Models\LotTransformation;
use App\Models\Message;
use App\Models\Order;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Rfq;
use App\Models\RfqCompany;
use App\Models\Species;
use App\Models\TimberLot;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VerificationBadge;
use App\Models\TransformationRequest;
use App\Notifications\CompanyVerifiedNotification;
use App\Notifications\ShipmentAssignedNotification;
use App\Notifications\TransformationRequestCreatedNotification;
use App\Notifications\WelcomeNotification;
use App\Notifications\MessageReceivedNotification;
use App\Notifications\OrderStatusChangedNotification;
use App\Notifications\PaymentConfirmedNotification;
use App\Notifications\QuoteAcceptedNotification;
use App\Notifications\QuoteReceivedNotification;
use App\Notifications\RfqRoutedToExporter;
use App\Services\LeadFlowService;
use App\Services\OrderService;
use Illuminate\Database\Seeder;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * The three accounts behind the one-click demo logins on /login.
 *
 * Nothing here invents a parallel universe of fixtures: the personas are
 * *attached* to the data the existing demo seeders already produce. The buyer
 * adopts the seeded RFQs (and the orders awarded on them) exactly the way
 * RegisterController adopts an account-free RFQ; the supplier joins the
 * flagship demo company on the `company_user` pivot.
 * There is deliberately no admin persona.
 *
 * Passwords are strong and random, are never printed, and are irrelevant to
 * the demo buttons — DemoLoginController resolves a persona to an account and
 * calls Auth::login(), so no password is ever transmitted or displayed.
 *
 * Idempotent, and safe standalone:
 *
 *     php artisan db:seed --class=DemoLoginSeeder
 *
 * Re-running it produces exactly one user per persona, re-uses the same
 * membership row, and re-adopts nothing (the RFQs already have a user_id).
 * It bootstraps only the prerequisites that are actually missing, so a second
 * run is cheap. It is deliberately NOT wired into DatabaseSeeder, which is
 * known not to be re-runnable (a pre-existing users_email_unique collision on
 * admin@cameroontimberhub.test), and adding a step there would make that worse
 * rather than better.
 */
class DemoLoginSeeder extends Seeder
{
    /** The flagship demo supplier the demo supplier account owns. */
    private const SUPPLIER_COMPANY = 'Kuété Timber Group Sarl';

    /** The dedicated demo company the `logistics` persona owns. */
    private const LOGISTICS_COMPANY = 'Bantu Freight Logistics Sarl';

    /** The dedicated demo company the `pending_supplier` persona owns. */
    private const PENDING_SUPPLIER_COMPANY = 'Nkolbisson Timber Traders Sarl';

    /** The dedicated demo company the `processor` persona owns. */
    private const PROCESSOR_COMPANY = 'Sanaga Sawmill Sarl';

    /** The dedicated demo company the `manufacturer` persona owns. */
    private const MANUFACTURER_COMPANY = 'Mvog-Betsi Furniture Works Sarl';

    /** The dedicated demo company the `artisan` persona owns. */
    private const ARTISAN_COMPANY = 'Atelier Ebang Menuiserie';

    /** The dedicated demo company the `retailer` persona owns. */
    private const RETAILER_COMPANY = 'Marché Mokolo Timber Yard Sarl';

    /** The dedicated demo company the `carbon_developer` persona owns. */
    private const CARBON_DEVELOPER_COMPANY = 'Dja Forest Carbon Sarl';

    /** Legacy demo company the `carbon_buyer` persona used to be a member of; the seeder now detaches it. */
    private const CARBON_BUYER_COMPANY = 'Equator Carbon Offsets Ltd';

    /** `non_trading`: a non-trading organisation (training provider, the closest valid OrganisationType). */
    private const NON_TRADING_COMPANY = 'Cameroon Timber Academy';

    /** Literal marker identifying the single demo transformation request (idempotency key). */
    private const DEMO_TRANSFORMATION_NOTE = 'Demo request: kiln-dry 30 m3 of sawn Iroko to 12% moisture.';

    public function run(): void
    {
        $this->ensurePrerequisites();

        $buyer = $this->persona('buyer');
        $supplier = $this->persona('supplier');
        $logistics = $this->persona('logistics');
        $pendingSupplier = $this->persona('pending_supplier');
        $processor = $this->persona('processor');
        $manufacturer = $this->persona('manufacturer');
        $artisan = $this->persona('artisan');
        $retailer = $this->persona('retailer');
        $carbonDeveloper = $this->persona('carbon_developer');

        $this->wireBuyer($buyer);
        $this->wireSupplier($supplier);
        $this->wireLogistics($logistics);
        $this->wirePendingSupplier($pendingSupplier);
        $this->wireProcessor($processor);
        $this->wireManufacturer($manufacturer);
        $this->wireArtisan($artisan);
        $this->wireRetailer($retailer);
        $this->wireCarbonDeveloper($carbonDeveloper);
        $this->wireCarbonBuyer($this->persona('carbon_buyer'));
        $this->wireOrgPersona($this->persona('non_trading'), self::NON_TRADING_COMPANY, 'Cameroon Timber Academy', OrganisationType::TrainingProvider, 'Yaoundé', 'Centre', 'info@timberacademy.example', 'Cameroon Timber Academy trains sawmill and forestry workers and does not trade timber.');

        $this->seedNotifications($buyer, $supplier, $logistics);
        $this->seedOtherPersonaNotifications();

        $this->seedBuyerShipment($buyer);
        $this->seedBuyerFavorites($buyer);

        // Map pins for the "nearest sellers" screen (fills NULLs only).
        \App\Support\Geo\SeedCompanyCoordinates::apply();

        $this->command?->info('Demo personas ready: '.collect(config('demo.personas'))->pluck('email')->join(', '));
    }

    /* ------------------------------------------------------------- accounts */

    /**
     * One user per persona, keyed on the configured email so a re-run updates
     * rather than duplicates. The password is random on creation and left
     * alone afterwards — rotating it on every seed would invalidate nothing
     * useful and would churn the hash for no reason.
     */
    private function persona(string $key): User
    {
        $config = config("demo.personas.{$key}");

        if (! is_array($config) || ! isset($config['email'])) {
            throw new \RuntimeException("config('demo.personas.{$key}') is missing or malformed.");
        }

        return User::firstOrCreate(
            ['email' => $config['email']],
            [
                'name' => $config['name'] ?? Str::headline($key),
                // Never displayed, never logged, never needed by the buttons.
                'password' => Str::password(48),
                'email_verified_at' => now(),
            ],
        );
    }

    /* ---------------------------------------------------------------- buyer */

    /** Bookmarks a few real products and the flagship supplier so the favorites screen is populated. */
    private function seedBuyerFavorites(User $buyer): void
    {
        $products = Product::query()->where('status', ProductStatus::Active)->orderBy('id')->limit(3)->get();
        $company = Company::query()->where('legal_name', self::SUPPLIER_COMPANY)->first();

        foreach ($products->concat($company ? [$company] : []) as $target) {
            \App\Models\Favorite::query()->firstOrCreate([
                'user_id' => $buyer->getKey(),
                'favoritable_type' => $target::class,
                'favoritable_id' => $target->getKey(),
            ]);
        }
    }

    /**
     * The buyer stays a plain account: no company membership, no staff role.
     * It adopts the seeded RFQs so /account has real requests, quotes, orders
     * and receipts behind every tile.
     */
    private function wireBuyer(User $buyer): void
    {
        DB::transaction(function () use ($buyer): void {
            $rfqIds = Rfq::query()
                ->whereNull('user_id')
                ->where('source', 'seeder')
                ->pluck('id');

            if ($rfqIds->isNotEmpty()) {
                Rfq::whereIn('id', $rfqIds)->update([
                    'user_id' => $buyer->getKey(),
                    'buyer_name' => $buyer->name,
                    'buyer_email' => $buyer->email,
                ]);
            }

            // Orders carry their own denormalised buyer id (OrderService copies
            // it off the RFQ at award time), so an adoption after the award has
            // to bring them along.
            Order::query()
                ->whereNull('user_id')
                ->whereIn('rfq_id', Rfq::query()->where('user_id', $buyer->getKey())->select('id'))
                ->update(['user_id' => $buyer->getKey()]);
        });
    }

    /* ------------------------------------------------------------- supplier */

    /**
     * The supplier owns a real, verified demo company via `company_user`, so
     * the Filament exporter panel at /dashboard is genuinely scoped to data
     * that exists. Leads are materialised from the routings the demo seeders
     * already created, through the same LeadFlowService the live intake uses.
     */
    private function wireSupplier(User $supplier): void
    {
        $company = Company::query()->where('legal_name', self::SUPPLIER_COMPANY)->first()
            ?? Company::query()->publiclyVisible()->first()
            ?? Company::query()->first();

        if ($company === null) {
            $this->command?->warn('DemoLoginSeeder: no demo company found — run DemoCompanySeeder first.');

            return;
        }

        // `DemoCompanySeeder`'s companies predate the `type` column and may
        // never have had one set — without it, the API's role/organisation
        // gating can't tell a seller from a haulier (auth/me's
        // company.type comes back null). Mirror the logistics persona's
        // force-fill below: this is a demo fixture, not live data, so
        // stamping a sensible default here is safe.
        // The flagship demo company predates the `type` column and was
        // backfilled as `manufacturer` from its legacy supplier_type. The
        // `supplier` persona must sign in to a `supplier`-type company, so the
        // seeder repairs it (idempotent; keyed on the legal name) rather than
        // creating a duplicate company that would orphan its products, lots,
        // quotes, orders and conversations.
        if ($company->legal_name === self::SUPPLIER_COMPANY
            ? $company->type !== OrganisationType::Supplier
            : $company->type === null) {
            $company->forceFill(['type' => OrganisationType::Supplier])->save();
        }

        if ($company->legal_name === self::SUPPLIER_COMPANY && $company->status !== CompanyStatus::Verified) {
            $company->forceFill(['status' => CompanyStatus::Verified, 'verified_at' => $company->verified_at ?? now()])->save();
        }

        $this->seedSupplierBoardData($company);

        // `company_user_primary_idx` is a unique index on (company_id) WHERE
        // is_primary — so a company can only ever have one primary member. The
        // flagship demo company already has one, and claiming it here would
        // both break re-runs and demote the real owner. Take primary only when
        // the seat is genuinely free (and never steal it from someone else).
        $primaryTaken = DB::table('company_user')
            ->where('company_id', $company->getKey())
            ->where('is_primary', true)
            ->where('user_id', '!=', $supplier->getKey())
            ->exists();

        $supplier->companies()->syncWithoutDetaching([
            $company->getKey() => ['role' => 'owner', 'is_primary' => ! $primaryTaken],
        ]);

        // The company that actually won the demo order, when it is not the
        // flagship one, so the panel's Orders tab is never empty.
        $orderCompanyId = Order::query()->whereNotNull('company_id')->value('company_id');

        if ($orderCompanyId !== null && (int) $orderCompanyId !== (int) $company->getKey()) {
            $supplier->companies()->syncWithoutDetaching([
                $orderCompanyId => ['role' => 'owner', 'is_primary' => false],
            ]);
        }

        $this->seedSupplierConversation($supplier, $company);

        $leads = app(LeadFlowService::class);
        $companyIds = $supplier->companies()->pluck('companies.id');

        RfqCompany::query()
            ->whereIn('company_id', $companyIds)
            ->with('rfq')
            ->get()
            ->each(function (RfqCompany $routing) use ($leads): void {
                if ($routing->rfq !== null) {
                    $leads->createFromRouting($routing);
                }
            });

        $this->seedFleet($company);
    }

    /**
     * A couple of vehicles and drivers so the exporter panel's Fleet
     * resources are not empty in the demo. One document is deliberately near
     * expiry so the derived "Expiring soon" compliance state is visible.
     * Idempotent on the (company_id, registration_number/license_number)
     * unique indexes.
     */
    private function seedFleet(Company $company): void
    {
        $truck = Vehicle::query()->firstOrCreate(
            ['company_id' => $company->getKey(), 'registration_number' => 'CE-4821-A'],
            ['type' => 'truck', 'capacity_tonnes' => 18.00, 'is_active' => true],
        );

        Vehicle::query()->firstOrCreate(
            ['company_id' => $company->getKey(), 'registration_number' => 'LT-1907-B'],
            ['type' => 'trailer', 'capacity_tonnes' => 32.00, 'is_active' => true],
        );

        $driver = Driver::query()->firstOrCreate(
            ['company_id' => $company->getKey(), 'license_number' => 'CMR-DL-448120'],
            ['name' => 'Emmanuel Fotso', 'phone' => '+237677123045', 'is_active' => true],
        );

        Driver::query()->firstOrCreate(
            ['company_id' => $company->getKey(), 'license_number' => 'CMR-DL-771903'],
            ['name' => 'Bernadette Ayissi', 'phone' => '+237699884210', 'is_active' => true],
        );

        if ($truck->documents()->doesntExist()) {
            $truck->documents()->create([
                'type' => 'insurance_certificate',
                'original_filename' => 'ce-4821-a-insurance.pdf',
                'disk' => 'documents',
                'storage_path' => 'demo/fleet/ce-4821-a-insurance.pdf',
                'mime_type' => 'application/pdf',
                'file_size' => 1024,
                'issuer' => 'Chanas Assurances',
                'issued_at' => now()->subMonths(11),
                'expires_at' => now()->addDays(21),
            ]);
        }

        if ($driver->documents()->doesntExist()) {
            $driver->documents()->create([
                'type' => 'drivers_license',
                'original_filename' => 'cmr-dl-448120.pdf',
                'disk' => 'documents',
                'storage_path' => 'demo/fleet/cmr-dl-448120.pdf',
                'mime_type' => 'application/pdf',
                'file_size' => 1024,
                'issuer' => 'MINTRANSPORTS',
                'issued_at' => now()->subYears(3),
                'expires_at' => now()->addYears(2),
            ]);
        }
    }

    /* ----------------------------------------------------------- logistics */

    /**
     * A dedicated `OrganisationType::Logistics` company, owned by this
     * persona, with its own fleet — so `GET /supplier/fleet/vehicles`
     * returns real rows for a caller whose *only* company is a logistics
     * one (FleetApiScope::eligible() checks `company.type`, not a role).
     * Idempotent on the company slug/legal_name and the `company_user`
     * pivot.
     */
    private function wireLogistics(User $logistics): void
    {
        $company = Company::firstOrCreate(
            ['slug' => Str::slug(self::LOGISTICS_COMPANY)],
            [
                'legal_name' => self::LOGISTICS_COMPANY,
                'trade_name' => 'Bantu Freight',
                'type' => OrganisationType::Logistics,
                'status' => CompanyStatus::Verified,
                'country_code' => 'CM',
                'city' => 'Douala',
                'region' => 'Littoral',
                'email' => 'ops@bantufreight.example',
                'phone' => '+237 6 88 00 00 00',
                'description' => 'Bantu Freight Logistics moves containerised and bulk timber between the Douala/Kribi ports and inland mills.',
                'verified_at' => now(),
            ],
        );

        if ($company->type !== OrganisationType::Logistics) {
            $company->forceFill(['type' => OrganisationType::Logistics])->save();
        }

        $this->assignLogisticsPlan($company);

        $primaryTaken = DB::table('company_user')
            ->where('company_id', $company->getKey())
            ->where('is_primary', true)
            ->where('user_id', '!=', $logistics->getKey())
            ->exists();

        $logistics->companies()->syncWithoutDetaching([
            $company->getKey() => ['role' => 'owner', 'is_primary' => ! $primaryTaken],
        ]);

        $this->seedFleet($company);
        $this->seedLogisticsJobs($company);
    }

    /**
     * Carrier-side demo jobs for the logistics persona: three shipments
     * moved by this company (a pending booking request, one in transit with
     * two checkpoints, one delivered), one transport RFQ routed to it and a
     * buyer <-> logistics thread about that RFQ. Everything reuses existing
     * seeded orders and the demo buyer; every row is keyed on a literal
     * natural key (waybill / reference code / conversation tuple) so a re-run
     * creates nothing new. No factories: faker is absent in production.
     */
    private function seedLogisticsJobs(Company $carrier): void
    {
        $buyer = User::query()->where('email', config('demo.personas.buyer.email'))->first();
        $orders = Order::query()->orderBy('id')->limit(3)->get();

        if ($orders->isEmpty()) {
            return;
        }

        $truck = Vehicle::query()->where('company_id', $carrier->getKey())->where('registration_number', 'CE-4821-A')->first();
        $driver = Driver::query()->where('company_id', $carrier->getKey())->where('license_number', 'CMR-DL-448120')->first();

        $jobs = [
            ['DEMO-WB-PENDING', ShipmentCarrierStatus::Pending, 'Douala Port', 'Yaoundé', []],
            ['DEMO-WB-TRANSIT', ShipmentCarrierStatus::Accepted, 'Kribi Port', 'Douala', [
                [TrackingCheckpointStatus::Dispatched, 'Kribi Port', 14],
                [TrackingCheckpointStatus::InTransit, 'Edéa', 6],
            ]],
            ['DEMO-WB-DELIVERED', ShipmentCarrierStatus::Accepted, 'Douala Port', 'Bafoussam', [
                [TrackingCheckpointStatus::Dispatched, 'Douala Port', 96],
                [TrackingCheckpointStatus::InTransit, 'Nkongsamba', 72],
                [TrackingCheckpointStatus::Delivered, 'Bafoussam', 48],
            ]],
        ];

        foreach ($jobs as $i => [$waybill, $status, $origin, $destination, $checkpoints]) {
            $order = $orders[$i % $orders->count()];
            $live = $status === ShipmentCarrierStatus::Accepted;

            $shipment = Shipment::query()->firstOrCreate(
                ['waybill_number' => $waybill],
                [
                    'order_id' => $order->getKey(),
                    'carrier_company_id' => $carrier->getKey(),
                    'carrier_status' => $status,
                    'carrier_responded_at' => $live ? now()->subDays(4) : null,
                    'vehicle_id' => $live ? $truck?->getKey() : null,
                    'driver_id' => $live ? $driver?->getKey() : null,
                    'origin' => $origin,
                    'destination' => $destination,
                ],
            );

            foreach ($checkpoints as $n => [$cpStatus, $location, $hoursAgo]) {
                CheckpointUpdate::query()->firstOrCreate(
                    ['trackable_type' => Shipment::class, 'trackable_id' => $shipment->getKey(), 'status' => $cpStatus->value],
                    [
                        'tracking_token' => $waybill.'-'.($n + 1),
                        'location' => $location,
                        'occurred_at' => now()->subHours($hoursAgo),
                        'notes' => 'Demo checkpoint',
                    ],
                );
            }
        }

        $rfq = Rfq::query()->firstOrCreate(
            ['reference_code' => 'DEMO-TRANSPORT-001'],
            [
                'type' => RfqType::Transport,
                'title' => 'Haul 40 m3 sawn Sapele, Kribi to Douala',
                'buyer_name' => $buyer?->name ?? 'Demo Buyer',
                'buyer_email' => $buyer?->email ?? config('demo.personas.buyer.email'),
                'user_id' => $buyer?->getKey(),
                'buyer_country_code' => 'CM',
                'destination_country_code' => 'CM',
                'notes' => 'Need a flatbed truck for 40 m3 of sawn Sapele from Kribi Port to Douala this week.',
                'status' => RfqStatus::Approved,
                'visibility' => 'private',
                'source' => 'seeder-logistics',
            ],
        );

        RfqCompany::query()->firstOrCreate(
            ['rfq_id' => $rfq->getKey(), 'company_id' => $carrier->getKey()],
            ['status' => 'sent', 'routed_at' => now()->subDays(1)],
        );

        if ($buyer === null) {
            return;
        }

        $logistics = $carrier->users()->first();

        $conversation = Conversation::query()->firstOrCreate(
            ['user_id' => $buyer->getKey(), 'company_id' => $carrier->getKey(), 'rfq_id' => $rfq->getKey()],
            ['subject' => 'Transport request: Kribi to Douala', 'topic' => 'rfq', 'status' => 'open', 'last_message_at' => now()->subHours(3)],
        );

        ConversationParticipant::query()->firstOrCreate(
            ['conversation_id' => $conversation->getKey(), 'user_id' => $buyer->getKey()],
            ['role' => ConversationParticipant::ROLE_BUYER],
        );

        if ($logistics !== null) {
            ConversationParticipant::query()->firstOrCreate(
                ['conversation_id' => $conversation->getKey(), 'user_id' => $logistics->getKey()],
                ['role' => ConversationParticipant::ROLE_SUPPLIER, 'company_id' => $carrier->getKey()],
            );
        }

        if ($conversation->messages()->doesntExist()) {
            $conversation->messages()->create([
                'sender_user_id' => $buyer->getKey(),
                'type' => 'text',
                'body' => 'Hello, can you move 40 m3 of sawn Sapele from Kribi to Douala this week?',
            ]);

            if ($logistics !== null) {
                $conversation->messages()->create([
                    'sender_user_id' => $logistics->getKey(),
                    'sender_company_id' => $carrier->getKey(),
                    'type' => 'text',
                    'body' => 'Yes, we have a flatbed available Thursday. We will send a rate shortly.',
                ]);
            }
        }
    }

    /* ------------------------------------------------- logistics plan (D-2) */

    /**
     * Logistics operators do not list products, so they must not sit on the
     * `sell` (supplier) segment. A dedicated `logistics`-segment Free plan is
     * created by literal updateOrCreate and attached to this one company
     * (and to its subscription rows, if any, so effectivePlan() agrees).
     */
    private function assignLogisticsPlan(Company $company): void
    {
        $plan = Plan::updateOrCreate(
            ['slug' => 'logistics-free'],
            [
                'name' => 'Logistics Free',
                'segment' => 'logistics',
                'price_amount' => 0,
                'price_currency' => 'XAF',
                'billing_period' => 'yearly',
                'sort_order' => 0,
                'is_active' => true,
                'description' => 'Carrier access: transport requests, shipments and fleet.',
                'features' => ['max_gallery' => 3, 'verified_badge' => false, 'leads_receive' => true, 'featured' => false],
            ],
        );

        if ((int) $company->plan_id !== (int) $plan->getKey()) {
            $company->forceFill(['plan_id' => $plan->getKey()])->save();
        }

        DB::table('subscriptions')
            ->where('company_id', $company->getKey())
            ->where('plan_id', '!=', $plan->getKey())
            ->update(['plan_id' => $plan->getKey()]);
    }

    /* ---------------------------------------------- buyer shipment (D-4) */

    /**
     * The buyer's shipped order must have shipment records. Keyed on a waybill
     * derived from the order's own reference (DEMO-WB-<last 5>), carrier = the
     * demo logistics company, two checkpoints. Runs after notifications so the
     * order is already Shipped.
     */
    private function seedBuyerShipment(User $buyer): void
    {
        $carrier = Company::query()->where('slug', Str::slug(self::LOGISTICS_COMPANY))->first();

        $order = Order::query()
            ->where('user_id', $buyer->getKey())
            ->where('status', OrderStatus::Shipped)
            ->latest('id')
            ->first()
            ?? Order::query()->where('user_id', $buyer->getKey())->latest('id')->first();

        if ($carrier === null || $order === null || blank($order->reference_code)) {
            return;
        }

        $waybill = 'DEMO-WB-'.substr((string) $order->reference_code, -5);

        $truck = Vehicle::query()->where('company_id', $carrier->getKey())->where('registration_number', 'CE-4821-A')->first();
        $driver = Driver::query()->where('company_id', $carrier->getKey())->where('license_number', 'CMR-DL-448120')->first();

        $shipment = Shipment::query()->firstOrCreate(
            ['waybill_number' => $waybill],
            [
                'order_id' => $order->getKey(),
                'carrier_company_id' => $carrier->getKey(),
                'carrier_status' => ShipmentCarrierStatus::Accepted,
                'carrier_responded_at' => now()->subDays(2),
                'vehicle_id' => $truck?->getKey(),
                'driver_id' => $driver?->getKey(),
                'origin' => 'Douala Port',
                'destination' => 'Antwerp',
            ],
        );

        foreach ([
            [TrackingCheckpointStatus::Dispatched, 'Douala Port', 40],
            [TrackingCheckpointStatus::InTransit, 'Gulf of Guinea', 12],
        ] as $n => [$cpStatus, $location, $hoursAgo]) {
            CheckpointUpdate::query()->firstOrCreate(
                ['trackable_type' => Shipment::class, 'trackable_id' => $shipment->getKey(), 'status' => $cpStatus->value],
                [
                    'tracking_token' => $waybill.'-'.($n + 1),
                    'location' => $location,
                    'occurred_at' => now()->subHours($hoursAgo),
                    'notes' => 'Demo checkpoint',
                ],
            );
        }
    }

    /* ----------------------------------------- supplier board data (D-6) */

    /**
     * Open buyer requests (public, approved, unrouted => they appear on the
     * supplier's "open buyer requests" board), capacities and compliance
     * documents for the demo supplier company. Literal natural keys only.
     */
    private function seedSupplierBoardData(Company $company): void
    {
        $buyer = User::query()->where('email', config('demo.personas.buyer.email'))->first();

        $requests = [
            ['DEMO-SUPPLIER-RFQ-001', 'Iroko sawn timber for decking', 'iroko', 'sawn', 'Grade A', '32mm x 145mm x 4000mm', 60, 'm3', 'BE', 'Antwerp', 'Marta Devos', 'Devos Hardwoods NV', 'marta.devos@devoshardwoods.example', true],
            ['DEMO-SUPPLIER-RFQ-002', 'Sapele logs for veneer production', 'sapele', 'logs', 'Prime', '60cm+ diameter, 4m+ length', 250, 'm3', 'IT', 'Genoa', 'Luca Ferri', 'Ferri Impiallacciati Srl', 'luca@ferriimpiallacciati.example', false],
            ['DEMO-SUPPLIER-RFQ-003', 'Ayous kiln-dried boards', 'ayous', 'sawn', 'Select', '25mm x 200mm x 3000mm', 35, 'm3', 'FR', 'Le Havre', 'Camille Roux', 'Roux Menuiserie SAS', 'camille@rouxmenuiserie.example', false],
        ];

        foreach ($requests as [$ref, $title, $slug, $form, $grade, $dimensions, $qty, $unit, $country, $port, $name, $org, $email, $isDemoBuyer]) {
            $rfq = Rfq::query()->firstOrCreate(
                ['reference_code' => $ref],
                [
                    'type' => RfqType::Export,
                    'title' => $title,
                    'buyer_name' => $isDemoBuyer ? ($buyer?->name ?? $name) : $name,
                    'buyer_company' => $isDemoBuyer ? null : $org,
                    'buyer_email' => $isDemoBuyer ? ($buyer?->email ?? $email) : $email,
                    'user_id' => $isDemoBuyer ? $buyer?->getKey() : null,
                    'buyer_country_code' => $country,
                    'destination_country_code' => $country,
                    'incoterm' => 'FOB',
                    'shipping_port' => $port,
                    'notes' => 'Please quote FOB Douala with lead time and available volumes.',
                    'status' => RfqStatus::Approved,
                    'visibility' => 'public',
                    'email_verified_at' => now(),
                    'source' => 'seeder-supplier-board',
                ],
            );

            // Keep the demo requests open: refresh the deadline when it lapses.
            if ($rfq->deadline === null || $rfq->deadline->isPast()) {
                $rfq->forceFill(['deadline' => now()->addDays(30)->toDateString()])->save();
            }

            if ($rfq->items()->doesntExist()) {
                $species = Species::query()->where('slug', $slug)->first();

                $rfq->items()->create([
                    'species_id' => $species?->getKey(),
                    'species_text' => $species ? null : Str::headline($slug),
                    'form' => $form,
                    'grade' => $grade,
                    'dimensions' => $dimensions,
                    'quantity' => $qty,
                    'unit' => $unit,
                ]);
            }
        }

        foreach ([
            ['Log supply', 400, 'm3', 'month'],
            ['Sawn timber export', 250, 'm3', 'month'],
            ['Container loading', 12, 'containers', 'week'],
        ] as [$capability, $quantity, $unit, $period]) {
            Capacity::firstOrCreate(
                ['owner_type' => Company::class, 'owner_id' => $company->getKey(), 'capability' => $capability],
                ['quantity' => $quantity, 'unit' => $unit, 'period' => $period],
            );
        }

        // Placeholder paths follow the demo fleet documents' convention; the
        // listing endpoints never touch the file, only download() would.
        foreach ([
            ['business_registration', 'rccm-kuete-timber.pdf', DocumentStatus::Approved, DocumentVisibility::BuyerVisible, '-18 months', null],
            ['tax_clearance', 'niu-kuete-timber.pdf', DocumentStatus::Approved, DocumentVisibility::Private, '-6 months', '+6 months'],
            ['legality_certificate', 'cobam-legality-kuete-timber.pdf', DocumentStatus::Pending, DocumentVisibility::Private, '-1 month', '+11 months'],
        ] as [$typeKey, $filename, $status, $visibility, $issued, $expires]) {
            // A tiny real PDF so the download link works (a missing file would
            // make the storage layer throw). Written whenever it is absent, so
            // an already-seeded database heals on re-seed.
            $demoPath = 'demo/company-documents/'.$filename;

            if (! \Illuminate\Support\Facades\Storage::disk('documents')->exists($demoPath)) {
                \Illuminate\Support\Facades\Storage::disk('documents')->put($demoPath, self::demoPdf());
            }

            $type = DocumentType::query()->where('key', $typeKey)->first();

            if ($type === null || CompanyDocument::query()->where('company_id', $company->getKey())->where('document_type_id', $type->getKey())->exists()) {
                continue;
            }

            CompanyDocument::query()->create([
                'company_id' => $company->getKey(),
                'document_type_id' => $type->getKey(),
                'original_filename' => $filename,
                'storage_path' => 'demo/company-documents/'.$filename,
                'disk' => 'documents',
                'mime_type' => 'application/pdf',
                'file_size' => 1024,
                'status' => $status,
                'visibility' => $visibility,
                'issue_date' => now()->modify($issued)->toDateString(),
                'expiry_date' => $expires ? now()->modify($expires)->toDateString() : null,
                'reviewed_at' => $status === DocumentStatus::Approved ? now()->subDays(20) : null,
            ]);
        }
    }

    /** Smallest valid single-page PDF; demo placeholder only. */
    private static function demoPdf(): string
    {
        return "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 300 144]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
    }

    /* ----------------------------------------------------- pending supplier */

    /**
     * A supplier company stuck at `CompanyStatus::Pending`, so the mobile
     * client's read-only/pending banner has a real account to render
     * against. Idempotent on the company slug and the `company_user` pivot;
     * the status is force-set back to Pending on every run so a stray
     * verification action elsewhere never silently "fixes" this persona.
     */
    private function wirePendingSupplier(User $pendingSupplier): void
    {
        $company = Company::firstOrCreate(
            ['slug' => Str::slug(self::PENDING_SUPPLIER_COMPANY)],
            [
                'legal_name' => self::PENDING_SUPPLIER_COMPANY,
                'trade_name' => 'Nkolbisson Timber',
                'type' => OrganisationType::Supplier,
                'status' => CompanyStatus::Pending,
                'country_code' => 'CM',
                'city' => 'Yaoundé',
                'region' => 'Centre',
                'email' => 'contact@nkolbissontimber.example',
                'phone' => '+237 6 77 00 00 00',
                'description' => 'Nkolbisson Timber Traders has applied to join the marketplace and is awaiting verification.',
            ],
        );

        if ($company->status !== CompanyStatus::Pending) {
            $company->forceFill(['status' => CompanyStatus::Pending])->save();
        }

        $primaryTaken = DB::table('company_user')
            ->where('company_id', $company->getKey())
            ->where('is_primary', true)
            ->where('user_id', '!=', $pendingSupplier->getKey())
            ->exists();

        $pendingSupplier->companies()->syncWithoutDetaching([
            $company->getKey() => ['role' => 'owner', 'is_primary' => ! $primaryTaken],
        ]);
    }

    /* ----------------------------------------------------------- processor */

    /**
     * A dedicated `OrganisationType::Processor` company: verified, with
     * capacity rows (so it is directory-visible on the Transformation
     * Network) and a real, completed `LotTransformation` (2 input lots -> 1
     * output lot) so the demo shows an actual mass-balance record rather
     * than an empty shell. Idempotent on the company slug/legal_name, the
     * `company_user` pivot, the capacity capability/period pair, and the
     * transformation's own `firstOrCreate` on processor+type+processed_at.
     */
    private function wireProcessor(User $processor): void
    {
        $company = Company::firstOrCreate(
            ['slug' => Str::slug(self::PROCESSOR_COMPANY)],
            [
                'legal_name' => self::PROCESSOR_COMPANY,
                'trade_name' => 'Sanaga Sawmill',
                'type' => OrganisationType::Processor,
                'status' => CompanyStatus::Verified,
                'country_code' => 'CM',
                'city' => 'Edéa',
                'region' => 'Littoral',
                'email' => 'ops@sanagasawmill.example',
                'phone' => '+237 6 90 00 00 00',
                'description' => 'Sanaga Sawmill processes logs into sawn timber for the domestic and export markets.',
                'verified_at' => now(),
            ],
        );

        if ($company->type !== OrganisationType::Processor) {
            $company->forceFill(['type' => OrganisationType::Processor])->save();
        }

        $this->attachPrimary($processor, $company);

        Capacity::firstOrCreate(
            ['owner_type' => Company::class, 'owner_id' => $company->getKey(), 'capability' => 'Sawing'],
            ['quantity' => 500, 'unit' => 'm3', 'period' => 'month'],
        );

        Capacity::firstOrCreate(
            ['owner_type' => Company::class, 'owner_id' => $company->getKey(), 'capability' => 'Kiln drying'],
            ['quantity' => 150, 'unit' => 'm3', 'period' => 'month'],
        );

        $this->seedProcessorRequest($company);
        $this->seedProcessorConversation($processor, $company);

        if (! LotTransformation::query()->where('processor_company_id', $company->getKey())->exists()) {
            $speciesId = Species::query()->value('id');

            $inputOne = TimberLot::create($this->timberLotAttributes($company->getKey(), $speciesId, 40));
            $inputTwo = TimberLot::create($this->timberLotAttributes($company->getKey(), $speciesId, 25));
            $output = TimberLot::create($this->timberLotAttributes($company->getKey(), $speciesId, 52));

            LotTransformation::recordFor(
                processorCompanyId: $company->getKey(),
                transformationType: 'sawing',
                inputs: [
                    ['lot' => $inputOne, 'quantity' => 40],
                    ['lot' => $inputTwo, 'quantity' => 25],
                ],
                outputs: [
                    ['lot' => $output, 'quantity' => 52],
                ],
                processedAt: now()->subDays(4),
                notes: 'Demo sawing run: logs into Select & Better sawn timber.',
            );
        }
    }

    /**
     * One Pending transformation request from the flagship supplier company
     * to the demo processor, so the processor's inbox is never empty.
     */
    private function seedProcessorRequest(Company $processorCompany): void
    {
        $requester = Company::query()->where('legal_name', self::SUPPLIER_COMPANY)->first();

        if ($requester === null || TransformationRequest::query()->where('notes', self::DEMO_TRANSFORMATION_NOTE)->exists()) {
            return;
        }

        $request = TransformationRequest::create([
            'requester_company_id' => $requester->getKey(),
            'provider_company_id' => $processorCompany->getKey(),
            'requested_by_user_id' => $requester->users()->value('users.id'),
            'service' => 'drying',
            'species_id' => Species::query()->where('slug', 'iroko')->value('id'),
            'volume_m3' => 30,
            'input_description' => 'Green sawn Iroko, 50 mm thick.',
            'target_spec' => '12% moisture content, kiln dried.',
            'deadline' => now()->addDays(21)->toDateString(),
            'notes' => self::DEMO_TRANSFORMATION_NOTE,
            'status' => \App\Enums\TransformationRequestStatus::Pending->value,
            'timeline' => [],
        ]);

        $request->appendTimeline(\App\Enums\TransformationRequestStatus::Pending);
        $request->save();
    }

    /** A supplier <-> processor thread so the processor's inbox opens populated. */
    private function seedProcessorConversation(User $processor, Company $processorCompany): void
    {
        $requesterCompany = Company::query()->where('legal_name', self::SUPPLIER_COMPANY)->first();
        $requesterUser = $requesterCompany?->users()->first();

        if ($requesterCompany === null || $requesterUser === null) {
            return;
        }

        $conversation = Conversation::query()->firstOrCreate(
            ['user_id' => $requesterUser->getKey(), 'company_id' => $processorCompany->getKey(), 'subject' => 'Kiln drying capacity for 30 m3 Iroko'],
            ['topic' => 'general', 'status' => 'open', 'last_message_at' => now()->subHours(10)],
        );

        ConversationParticipant::query()->firstOrCreate(
            ['conversation_id' => $conversation->getKey(), 'user_id' => $requesterUser->getKey()],
            ['role' => ConversationParticipant::ROLE_BUYER],
        );

        ConversationParticipant::query()->firstOrCreate(
            ['conversation_id' => $conversation->getKey(), 'user_id' => $processor->getKey()],
            ['role' => ConversationParticipant::ROLE_SUPPLIER, 'company_id' => $processorCompany->getKey()],
        );

        if ($conversation->messages()->doesntExist()) {
            $conversation->messages()->create([
                'sender_user_id' => $requesterUser->getKey(),
                'type' => 'text',
                'body' => 'Hello, can you kiln-dry 30 m3 of sawn Iroko to 12% moisture within three weeks?',
            ]);
            $conversation->messages()->create([
                'sender_user_id' => $processor->getKey(),
                'sender_company_id' => $processorCompany->getKey(),
                'type' => 'text',
                'body' => 'Yes, our kiln has room next week. Please confirm the request in the app.',
            ]);
        }
    }

    /**
     * A buyer <-> supplier thread with messages on both sides, so the
     * supplier's inbox opens populated (participants are what the inbox
     * query scopes on).
     */
    private function seedSupplierConversation(User $supplier, Company $company): void
    {
        $buyer = User::query()->where('email', config('demo.personas.buyer.email'))->first();

        if ($buyer === null) {
            return;
        }

        $conversation = Conversation::query()->firstOrCreate(
            ['user_id' => $buyer->getKey(), 'company_id' => $company->getKey(), 'subject' => 'Iroko decking, 60 m3 FOB Douala'],
            ['topic' => 'general', 'status' => 'open', 'last_message_at' => now()->subHours(5)],
        );

        ConversationParticipant::query()->firstOrCreate(
            ['conversation_id' => $conversation->getKey(), 'user_id' => $buyer->getKey()],
            ['role' => ConversationParticipant::ROLE_BUYER],
        );

        ConversationParticipant::query()->firstOrCreate(
            ['conversation_id' => $conversation->getKey(), 'user_id' => $supplier->getKey()],
            ['role' => ConversationParticipant::ROLE_SUPPLIER, 'company_id' => $company->getKey()],
        );

        if ($conversation->messages()->doesntExist()) {
            $conversation->messages()->create([
                'sender_user_id' => $buyer->getKey(),
                'type' => 'text',
                'body' => 'Hello, can you supply 60 m3 of Iroko decking boards, FOB Douala?',
            ]);
            $conversation->messages()->create([
                'sender_user_id' => $supplier->getKey(),
                'sender_company_id' => $company->getKey(),
                'type' => 'text',
                'body' => 'Yes, we have the volume available. We will send a formal quote today.',
            ]);
        }
    }

    /* -------------------------------------------------------- manufacturer */

    /**
     * A dedicated `OrganisationType::Manufacturer` company: verified, with
     * capacity rows and a few real Active finished-goods Products so the
     * demo panel and marketplace both have something to show.
     */
    private function wireManufacturer(User $manufacturer): void
    {
        $company = Company::firstOrCreate(
            ['slug' => Str::slug(self::MANUFACTURER_COMPANY)],
            [
                'legal_name' => self::MANUFACTURER_COMPANY,
                'trade_name' => 'Mvog-Betsi Furniture',
                'type' => OrganisationType::Manufacturer,
                'status' => CompanyStatus::Verified,
                'country_code' => 'CM',
                'city' => 'Yaoundé',
                'region' => 'Centre',
                'email' => 'sales@mvogbetsifurniture.example',
                'phone' => '+237 6 91 00 00 00',
                'description' => 'Mvog-Betsi Furniture Works turns kiln-dried timber into finished furniture for the domestic market.',
                'verified_at' => now(),
            ],
        );

        if ($company->type !== OrganisationType::Manufacturer) {
            $company->forceFill(['type' => OrganisationType::Manufacturer])->save();
        }

        $this->attachPrimary($manufacturer, $company);

        Capacity::firstOrCreate(
            ['owner_type' => Company::class, 'owner_id' => $company->getKey(), 'capability' => 'Furniture'],
            ['quantity' => 200, 'unit' => 'units', 'period' => 'month'],
        );

        Capacity::firstOrCreate(
            ['owner_type' => Company::class, 'owner_id' => $company->getKey(), 'capability' => 'CNC'],
            ['quantity' => 80, 'unit' => 'units', 'period' => 'month'],
        );

        if ($company->products()->count() < 3) {
            foreach (['Iroko Dining Table', 'Sapele Bookshelf', 'Bubinga Office Desk'] as $name) {
                Product::firstOrCreate(
                    ['company_id' => $company->getKey(), 'name' => $name],
                    $this->productAttributes($company->getKey(), $name),
                );
            }
        }
    }

    /* -------------------------------------------------------------- artisan */

    /**
     * A dedicated `OrganisationType::Artisan` company: verified, with a
     * handful of small-batch Active Products so it is real inventory the
     * domestic/local marketplace search can find (DomesticMarketplaceService
     * just filters Product/Company — nothing else needed).
     */
    private function wireArtisan(User $artisan): void
    {
        $company = Company::firstOrCreate(
            ['slug' => Str::slug(self::ARTISAN_COMPANY)],
            [
                'legal_name' => self::ARTISAN_COMPANY,
                'trade_name' => 'Atelier Ebang',
                'type' => OrganisationType::Artisan,
                'status' => CompanyStatus::Verified,
                'country_code' => 'CM',
                'city' => 'Bafoussam',
                'region' => 'West',
                'email' => 'contact@atelierebang.example',
                'phone' => '+237 6 92 00 00 00',
                'description' => 'Atelier Ebang Menuiserie is a small-batch woodworking artisan making stools, boxes and carved decor.',
                'verified_at' => now(),
                'logo_path' => 'companies/demo/logo.png',
            ],
        );

        if ($company->type !== OrganisationType::Artisan) {
            $company->forceFill(['type' => OrganisationType::Artisan])->save();
        }

        $this->attachPrimary($artisan, $company);

        if ($company->products()->count() < 3) {
            foreach (['Carved Ebony Stool', 'Bamboo Storage Box', 'Hand-Carved Wall Decor'] as $name) {
                Product::firstOrCreate(
                    ['company_id' => $company->getKey(), 'name' => $name],
                    $this->productAttributes($company->getKey(), $name),
                );
            }
        }

        $this->ensurePubliclyVisible($company);
    }

    /* ------------------------------------------------------------- retailer */

    /**
     * A dedicated `OrganisationType::Retailer` company: verified, with a
     * region/city set (so local-market search filters have something real
     * to match) and a few Active Products representing yard stock.
     */
    private function wireRetailer(User $retailer): void
    {
        $company = Company::firstOrCreate(
            ['slug' => Str::slug(self::RETAILER_COMPANY)],
            [
                'legal_name' => self::RETAILER_COMPANY,
                'trade_name' => 'Marché Mokolo Timber Yard',
                'type' => OrganisationType::Retailer,
                'status' => CompanyStatus::Verified,
                'country_code' => 'CM',
                'city' => 'Yaoundé',
                'region' => 'Centre',
                'email' => 'yard@marchemokolotimber.example',
                'phone' => '+237 6 93 00 00 00',
                'description' => 'Marché Mokolo Timber Yard stocks sawn timber and boards for local walk-in buyers.',
                'verified_at' => now(),
                'logo_path' => 'companies/demo/logo.png',
            ],
        );

        if ($company->type !== OrganisationType::Retailer) {
            $company->forceFill(['type' => OrganisationType::Retailer])->save();
        }

        $this->attachPrimary($retailer, $company);

        if ($company->products()->count() < 4) {
            foreach ([
                'Ayous Sawn Timber 2x4',
                'Iroko Plank Bundle',
                'Sapele Board 25mm',
                'Framire Squared Timber',
            ] as $name) {
                Product::firstOrCreate(
                    ['company_id' => $company->getKey(), 'name' => $name],
                    $this->productAttributes($company->getKey(), $name),
                );
            }
        }

        $this->ensurePubliclyVisible($company);
    }

    /* ------------------------------------------------------ carbon developer */

    /**
     * A dedicated `OrganisationType::CarbonDeveloper` company: verified,
     * with a real `CarbonProject` (a valid GeoJSON boundary, area, estimated
     * credits) advanced from Draft to Submitted — the only legal transition
     * `CarbonRegistryStatus::Draft` allows — so the demo shows a project
     * mid-registry rather than a blank Draft.
     */
    private function wireCarbonDeveloper(User $carbonDeveloper): void
    {
        $company = Company::firstOrCreate(
            ['slug' => Str::slug(self::CARBON_DEVELOPER_COMPANY)],
            [
                'legal_name' => self::CARBON_DEVELOPER_COMPANY,
                'trade_name' => 'Dja Forest Carbon',
                'type' => OrganisationType::CarbonDeveloper,
                'status' => CompanyStatus::Verified,
                'country_code' => 'CM',
                'city' => 'Djoum',
                'region' => 'South',
                'email' => 'projects@djaforestcarbon.example',
                'phone' => '+237 6 94 00 00 00',
                'description' => 'Dja Forest Carbon develops REDD+ carbon projects around the Dja Faunal Reserve buffer zone.',
                'verified_at' => now(),
            ],
        );

        if ($company->type !== OrganisationType::CarbonDeveloper) {
            $company->forceFill(['type' => OrganisationType::CarbonDeveloper])->save();
        }

        $this->attachPrimary($carbonDeveloper, $company);

        $project = CarbonProject::query()->where('company_id', $company->getKey())->first();

        if ($project === null) {
            $project = CarbonProject::create([
                'company_id' => $company->getKey(),
                'name' => 'Dja Buffer Zone Reforestation',
                'project_type' => 'reforestation',
                'region' => 'South',
                'description' => 'Community reforestation of the Dja Faunal Reserve buffer zone.',
                'status' => 'active',
                'area_hectares' => 1250.50,
                'estimated_credits_per_year' => 8400.00,
                'boundary' => [
                    'type' => 'Polygon',
                    'coordinates' => [[
                        [12.5000, 2.8000],
                        [12.5400, 2.8000],
                        [12.5400, 2.8400],
                        [12.5000, 2.8400],
                        [12.5000, 2.8000],
                    ]],
                ],
            ]);
        }

        if ($project->registry_status === CarbonRegistryStatus::Draft
            && $project->registry_status->canTransitionTo(CarbonRegistryStatus::Submitted)) {
            $project->transitionTo(CarbonRegistryStatus::Submitted);
        }
    }

    /**
     * Satisfies every `Company::scopePubliclyVisible()` predicate (verified
     * status, logo_path, description, region, a species, a public contact,
     * an active verification badge) so this persona's products actually
     * appear in `DomesticMarketplaceService`'s search — mirrors
     * `DomesticMarketDemoSeeder::ensurePubliclyVisible()` exactly, the
     * established pattern for a "real, findable" demo company. `logo_path`
     * is set on the company's own `firstOrCreate()` call above; this
     * back-fills it on a company that already existed before that field was
     * added, so a re-run of an already-seeded persona still becomes visible.
     */
    private function ensurePubliclyVisible(Company $company): void
    {
        if (blank($company->logo_path)) {
            $company->forceFill(['logo_path' => 'companies/demo/logo.png'])->save();
        }

        $company->contacts()->firstOrCreate(
            ['company_id' => $company->getKey(), 'is_public' => true],
            ['name' => 'Sales Desk', 'title' => 'Sales', 'email' => $company->email, 'phone' => $company->phone],
        );

        if ($company->species()->doesntExist()) {
            $speciesId = Species::query()->value('id');

            if ($speciesId !== null) {
                $company->species()->syncWithoutDetaching([$speciesId]);
            }
        }

        VerificationBadge::firstOrCreate(
            ['company_id' => $company->getKey()],
            [
                'badge_type' => \App\Enums\BadgeType::VerifiedExporter,
                'status' => \App\Enums\BadgeStatus::Active,
                'issued_at' => now(),
                'valid_until' => now()->addYear()->toDateString(),
                'is_public' => true,
                'reference_code' => 'CTH-DOM-'.str_pad((string) $company->getKey(), 4, '0', STR_PAD_LEFT),
            ],
        );
    }

    /**
     * A literal TimberLot attribute set — deliberately NOT TimberLot::factory(),
     * which requires fakerphp/faker. That package is require-dev only and is
     * absent from a `composer install --no-dev` production deploy, so a
     * factory call here would fatal in production (as it did the first time
     * this method didn't exist). Every other persona in this seeder already
     * avoids factories for the same reason.
     *
     * @return array<string, mixed>
     */
    private function timberLotAttributes(int $companyId, ?int $speciesId, float $volumeM3): array
    {
        return [
            'company_id' => $companyId,
            'species_id' => $speciesId,
            'product_form' => 'sawn_timber',
            'grade' => 'Select & Better',
            'quantity' => $volumeM3,
            'volume_m3' => $volumeM3,
            'unit' => 'm3',
            'origin_country' => 'CM',
            'origin_region' => 'Littoral',
            'available_quantity' => $volumeM3,
            'reserved_quantity' => 0,
            'price_currency' => 'XAF',
            'legality_evidence_status' => 'not_assessed',
            'traceability_status' => 'not_traceable',
            'inspection_status' => 'not_inspected',
            'status' => \App\Enums\TimberLotStatus::Available,
        ];
    }

    /**
     * A literal Product attribute set — see timberLotAttributes()'s docblock
     * for why this avoids Product::factory() (fakerphp/faker is absent from
     * a production `composer install --no-dev`).
     *
     * @return array<string, mixed>
     */
    private function productAttributes(int $companyId, string $name): array
    {
        return [
            'company_id' => $companyId,
            'species_id' => Species::query()->value('id'),
            'name' => $name,
            'product_type' => \App\Enums\ProductType::SawnTimber,
            'description' => 'Demo listing seeded for the '.$name.' persona showcase.',
            'price_amount' => 450000,
            'price_currency' => 'XAF',
            'price_unit' => \App\Enums\PriceUnit::CubicMetre,
            'moq_quantity' => 20,
            'moq_unit' => \App\Enums\PriceUnit::CubicMetre,
            'grade' => 'Select & Better',
            'thickness_mm' => 50,
            'width_min_mm' => 100,
            'width_max_mm' => 250,
            'length_min_m' => 2.4,
            'length_max_m' => 6.0,
            'moisture_content' => '12% - 15% (KD)',
            'origin' => 'Cameroon',
            'certification' => 'Legal Origin Verified',
            'status' => ProductStatus::Active,
            'is_featured' => false,
            'is_best_seller' => false,
            'reviews_count' => 0,
            'buyers_count' => 0,
        ];
    }

    /**
     * Shared "make this persona the (or a) primary member of this company"
     * logic, factored out of the logistics/pending_supplier blocks above —
     * never steals the primary seat from a real owner.
     */
    /** A verified company of the given type owned by a persona (idempotent on slug + pivot). */
    private function wireOrgPersona(User $user, string $legalName, string $tradeName, OrganisationType $type, string $city, string $region, string $email, string $description): void
    {
        $company = Company::firstOrCreate(
            ['slug' => Str::slug($legalName)],
            [
                'legal_name' => $legalName,
                'trade_name' => $tradeName,
                'type' => $type,
                'status' => CompanyStatus::Verified,
                'country_code' => 'CM',
                'city' => $city,
                'region' => $region,
                'email' => $email,
                'description' => $description,
                'verified_at' => now(),
            ],
        );

        if ($company->type !== $type) {
            $company->forceFill(['type' => $type])->save();
        }

        $this->attachPrimary($user, $company);
    }

    /**
     * carbon_buyer is a pure-demand account (RegisterAccount: no company), so
     * it must read as a buyer-side account in /auth/me and /dashboard: the
     * carbon_buyer + uyer spatie roles and NO company_user membership. An
     * earlier version of this seeder attached it to a uyer-type company, which
     * made it a seller (role=supplier) in the mobile app; re-running detaches it.
     * The orphaned demo company is left in place (harmless, idempotent).
     */
    private function wireCarbonBuyer(User $user): void
    {
        $company = Company::query()->where('slug', Str::slug(self::CARBON_BUYER_COMPANY))->first();

        if ($company !== null) {
            $user->companies()->detach($company->getKey());
        }

        foreach (['carbon_buyer', 'buyer'] as $role) {
            if (Role::query()->where('name', $role)->where('guard_name', 'web')->exists()) {
                $user->assignRole($role);
            }
        }
    }

    private function attachPrimary(User $user, Company $company): void
    {
        $primaryTaken = DB::table('company_user')
            ->where('company_id', $company->getKey())
            ->where('is_primary', true)
            ->where('user_id', '!=', $user->getKey())
            ->exists();

        $user->companies()->syncWithoutDetaching([
            $company->getKey() => ['role' => 'owner', 'is_primary' => ! $primaryTaken],
        ]);
    }

    /* ----------------------------------------------------------- notifications */

    /**
     * So the demo buyer's/supplier's/logistics's notification inbox is never
     * the one empty surface in an otherwise-populated demo. Every row here is
     * dispatched through the real notification classes against REAL existing
     * demo records (the RFQs/quotes/orders/messages the seeders above already
     * produced) — never a hand-crafted `data` array, so `reference`/`screen`
     * come straight out of each class's own `toArray()`.
     *
     * Idempotent: each persona's block is skipped once a notification of its
     * first seeded `type` already exists for that user.
     */
    private function seedNotifications(User $buyer, User $supplier, User $logistics): void
    {
        $this->seedBuyerNotifications($buyer);
        $this->seedSupplierNotifications($supplier);
        $this->seedLogisticsNotifications($logistics);
    }

    /**
     * Buyer: quote_received (RFQ-DEMO-00001's submitted quotes), order_status_changed
     * (the real awarded order, advanced to Shipped), payment_confirmed (a real
     * off-platform payment recorded on that same order via OrderService — the
     * exact service the live "record payment" action calls), and
     * message_received when MessagingSeeder has already produced a thread
     * with a supplier reply. dispute_reply is skipped: no Dispute exists
     * anywhere in the demo fixtures and nothing else seeds one, so inventing
     * one here would be a notification with no backing record.
     */
    private function seedBuyerNotifications(User $buyer): void
    {
        if ($buyer->notifications()->where('type', QuoteReceivedNotification::class)->exists()) {
            return;
        }

        $quote = Quote::query()
            ->whereHas('rfq', fn ($q) => $q->where('user_id', $buyer->getKey()))
            ->where('status', '!=', \App\Enums\QuoteStatus::Accepted)
            ->oldest('id')
            ->first();

        if ($quote !== null) {
            $buyer->notify(new QuoteReceivedNotification($quote));
            $this->backdateLatest($buyer, QuoteReceivedNotification::class, now()->subDays(3));
        }

        $order = Order::query()->where('user_id', $buyer->getKey())->latest('id')->first();

        if ($order !== null) {
            $from = $order->status;

            if ($order->status === OrderStatus::InProduction) {
                $order = app(OrderService::class)->ship($order);
            }

            if ($order->status !== $from) {
                $buyer->notify(new OrderStatusChangedNotification($order, $from, $order->status));
                $this->backdateLatest($buyer, OrderStatusChangedNotification::class, now()->subDays(1));
            }

            if ($order->payment_status === OrderPaymentStatus::Unpaid) {
                $order = app(OrderService::class)->recordPayment($order, (string) $order->total_amount, 'bank_transfer');
                $buyer->notify(new PaymentConfirmedNotification($order));
                $notification = $this->backdateLatest($buyer, PaymentConfirmedNotification::class, now()->subHours(2));
                $notification?->markAsRead();
            }

            $supplierMessage = Message::query()
                ->whereHas('conversation', fn ($q) => $q->where('user_id', $buyer->getKey()))
                ->where('sender_user_id', '!=', $buyer->getKey())
                ->latest('id')
                ->first();

            if ($supplierMessage !== null) {
                $buyer->notify(new MessageReceivedNotification($supplierMessage));
                $notification = $this->backdateLatest($buyer, MessageReceivedNotification::class, now()->subDays(5));
                $notification?->markAsRead();
            }
        }
    }

    /**
     * Supplier: rfq_routed (a real routing to the supplier's flagship demo
     * company), quote_accepted (the real quote that won the demo order, if
     * that company is the one that won it), and message_received mirroring
     * the buyer's thread from the supplier's side.
     */
    private function seedSupplierNotifications(User $supplier): void
    {
        if ($supplier->notifications()->where('type', RfqRoutedToExporter::class)->exists()) {
            return;
        }

        $companyIds = $supplier->companies()->pluck('companies.id');

        $routing = RfqCompany::query()
            ->whereIn('company_id', $companyIds)
            ->with('rfq')
            ->whereHas('rfq')
            ->oldest('id')
            ->first();

        if ($routing !== null && $routing->rfq !== null) {
            $company = Company::find($routing->company_id);

            if ($company !== null) {
                $supplier->notify(new RfqRoutedToExporter($routing->rfq, $company));
                $this->backdateLatest($supplier, RfqRoutedToExporter::class, now()->subDays(6));
            }
        }

        $winningQuote = Quote::query()
            ->whereIn('company_id', $companyIds)
            ->whereHas('rfq.orders')
            ->latest('id')
            ->first();

        if ($winningQuote !== null) {
            $supplier->notify(new QuoteAcceptedNotification($winningQuote));
            $notification = $this->backdateLatest($supplier, QuoteAcceptedNotification::class, now()->subDays(2));
            $notification?->markAsRead();
        }

        $buyerMessage = Message::query()
            ->whereHas('conversation', fn ($q) => $q->whereIn('company_id', $companyIds))
            ->whereHas('conversation', fn ($q) => $q->whereNotNull('user_id'))
            ->whereHas('sender', function ($q) use ($companyIds): void {
                $q->whereDoesntHave('companies', fn ($c) => $c->whereIn('companies.id', $companyIds));
            })
            ->latest('id')
            ->first();

        if ($buyerMessage !== null) {
            $supplier->notify(new MessageReceivedNotification($buyerMessage));
            $this->backdateLatest($supplier, MessageReceivedNotification::class, now()->subHours(6));
        }
    }

    /**
     * Logistics: no seeded notification type actually fits this persona.
     * `DocumentUploadedNotification` — the only class that resembles a
     * company/fleet document event — requires a real `Order` in its
     * constructor (`OrderLifecycleService::attachDocuments()` is its only
     * trigger), and the logistics persona's company is never a party to any
     * demo order: it exists solely to expose `GET /supplier/fleet/vehicles`
     * for an `OrganisationType::Logistics` company. There is currently no
     * notification class modelled around a company/vehicle/driver document,
     * so nothing is seeded here rather than forcing a fake fit.
     */
    private function seedLogisticsNotifications(User $logistics): void
    {
        // No dedicated class exists for company/fleet documents, but the
        // carrier IS assigned real shipments (seedLogisticsJobs), so a
        // "new booking request" for the pending waybill is truthful.
        $shipment = Shipment::query()->where('waybill_number', 'DEMO-WB-PENDING')->first();

        if ($shipment !== null) {
            $this->storeNotification($logistics, ShipmentAssignedNotification::class, (new ShipmentAssignedNotification($shipment, true))->toArray($logistics), now()->subHours(8), false);
        }
    }

    /**
     * Processor, carbon developer, carbon buyer and non-trading personas:
     * an in-app inbox so no reviewer lands on an empty notification centre.
     * Rows are written straight to the database channel (no mail/push to the
     * demo addresses). Idempotent: one row per (user, type).
     */
    private function seedOtherPersonaNotifications(): void
    {
        $processor = User::query()->where('email', config('demo.personas.processor.email'))->first();
        $request = TransformationRequest::query()->where('notes', self::DEMO_TRANSFORMATION_NOTE)->first();

        if ($processor !== null && $request !== null) {
            $this->storeNotification($processor, TransformationRequestCreatedNotification::class, (new TransformationRequestCreatedNotification($request))->toArray($processor), now()->subDays(1), false);
        }

        foreach (['carbon_developer', 'non_trading'] as $key) {
            $user = User::query()->where('email', config("demo.personas.{$key}.email"))->first();
            $company = $user?->companies()->first();

            if ($user !== null && $company !== null) {
                $this->storeNotification($user, CompanyVerifiedNotification::class, (new CompanyVerifiedNotification($company))->toArray($user), now()->subDays(2), false);
            }
        }

        $carbonBuyer = User::query()->where('email', config('demo.personas.carbon_buyer.email'))->first();

        if ($carbonBuyer !== null) {
            $this->storeNotification($carbonBuyer, WelcomeNotification::class, [
                'type' => 'welcome',
                'title' => 'Welcome to Cameroon Timber Hub',
                'body' => 'Browse verified carbon projects and request credits directly from project developers.',
                'screen' => 'carbon_projects',
            ], now()->subDays(1), false);
        }
    }

    /** One database-notification row per (user, type); skipped when present. */
    private function storeNotification(User $user, string $type, array $data, \Illuminate\Support\Carbon $at, bool $read): void
    {
        if ($user->notifications()->where('type', $type)->exists()) {
            return;
        }

        $user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => $type,
            'data' => $data,
            'read_at' => $read ? $at : null,
            'created_at' => $at,
            'updated_at' => $at,
        ]);
    }

    /**
     * The notification `notify()` just created is always the newest row for
     * this user of this class — fetch it and move its `created_at` back so
     * the inbox has realistic age variety instead of a single timestamp.
     */
    private function backdateLatest(User $user, string $type, \Illuminate\Support\Carbon $at): ?DatabaseNotification
    {
        $notification = $user->notifications()->where('type', $type)->latest('created_at')->first();

        $notification?->forceFill(['created_at' => $at])->save();

        return $notification;
    }

    /* -------------------------------------------------------- prerequisites */

    /**
     * Bootstrap only what is actually missing, so the seeder works standalone
     * on an empty database and is nearly free on a re-run.
     */
    private function ensurePrerequisites(): void
    {
        if (Role::query()->doesntExist()) {
            $this->call(RolesAndPermissionsSeeder::class);
        }

        // Plans carry the feature flags (leads_receive etc.) that put open
        // requests on the supplier board; a plan-less database hides them.
        if (Plan::query()->doesntExist()) {
            $this->call(PlanSeeder::class);
        }

        if (DocumentType::query()->doesntExist()) {
            $this->call(DocumentTypeSeeder::class);
        }

        if (Species::query()->doesntExist()) {
            $this->call(SpeciesSeeder::class);
        }

        if (Company::query()->doesntExist()) {
            $this->call([DemoCompanySeeder::class, ProductSeeder::class]);
        }

        if (Rfq::query()->doesntExist()) {
            $this->call([QuoteSeeder::class, OrderSeeder::class]);
        }
    }
}

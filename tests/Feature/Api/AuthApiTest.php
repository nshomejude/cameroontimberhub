<?php

use App\Models\Company;
use App\Models\Rfq;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

/* ------------------------------------------------------------- register */

it('registers a buyer and returns a usable token', function () {
    $response = $this->postJson('/api/v1/auth/register', [
        'terms_accepted' => true,
        'name' => 'Amina Buyer',
        'email' => 'Amina@Example.com',
        'password' => 'correct-horse-battery-staple',
        'device_name' => 'pixel-8',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.user.email', 'amina@example.com')
        ->assertJsonPath('data.user.name', 'Amina Buyer')
        ->assertJsonStructure(['data' => ['token', 'user' => ['id', 'name', 'email']]]);

    $user = User::whereEmail('amina@example.com')->firstOrFail();

    expect($user->password)->not->toBe('correct-horse-battery-staple')
        ->and(Hash::check('correct-horse-battery-staple', $user->password))->toBeTrue()
        // Buyer path: no company created, no staff role.
        ->and($user->companies()->exists())->toBeFalse();

    // The token actually authenticates.
    $this->withToken($response->json('data.token'))
        ->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.email', 'amina@example.com');
});

it('adopts account-free RFQs raised under the same address only once the email is verified', function () {
    $rfq = Rfq::factory()->create(['buyer_email' => 'legacy@example.com', 'user_id' => null]);

    $this->postJson('/api/v1/auth/register', [
        'terms_accepted' => true,
        'name' => 'Legacy Buyer',
        'email' => 'legacy@example.com',
        'password' => 'correct-horse-battery-staple',
    ])->assertCreated();

    // Unverified address: no takeover of someone else's RFQs at signup.
    expect($rfq->fresh()->user_id)->toBeNull();

    $user = User::whereEmail('legacy@example.com')->firstOrFail();
    $this->get(\Illuminate\Support\Facades\URL::temporarySignedRoute('verification.verify', now()->addHour(), [
        'id' => $user->getKey(), 'hash' => sha1($user->email),
    ]))->assertRedirect();

    expect($rfq->fresh()->user_id)->toBe($user->getKey());
});

it('never leaks the password hash through the account payload', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/auth/me')->assertOk();

    expect(array_keys($response->json('data')))
        ->toEqualCanonicalizing(['id', 'name', 'email', 'phone', 'locale', 'job_title', 'country', 'timezone', 'bio', 'avatar_url', 'email_verified', 'email_verified_at', 'created_at', 'role', 'account_type', 'roles', 'company', 'capabilities']);
});

/* --------------------------------------------------------- RBAC (auth/me) */

it('resolves role/roles/company/capabilities for a plain buyer', function () {
    $user = User::factory()->create();

    $this->actingAs($user, 'sanctum')->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.role', 'buyer')
        ->assertJsonPath('data.roles', [])
        ->assertJsonPath('data.company', null)
        ->assertJsonPath('data.capabilities', ['rfq.create', 'quote.respond', 'order.view', 'dispute.file', 'trade_assurance.confirm', 'message.send']);
});

it('resolves role/roles/company/capabilities for a supplier company owner', function () {
    $user = User::factory()->create();
    $company = Company::factory()->create(['type' => \App\Enums\OrganisationType::Manufacturer]);
    $company->users()->attach($user, ['role' => 'owner', 'is_primary' => true]);

    $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.role', 'supplier')
        ->assertJsonPath('data.roles', [])
        ->assertJsonPath('data.company.id', $company->id)
        ->assertJsonPath('data.company.role', 'owner')
        ->assertJsonPath('data.company.type', 'manufacturer');

    expect($response->json('data.capabilities'))->toContain('product.manage');
});

it('surfaces company.type as the real OrganisationType value for a logistics company', function () {
    $user = User::factory()->create();
    $company = Company::factory()->create(['type' => \App\Enums\OrganisationType::Logistics]);
    $company->users()->attach($user, ['role' => 'owner', 'is_primary' => true]);

    $this->actingAs($user, 'sanctum')->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.company.type', 'logistics');
});

it('resolves role/roles for staff, staff wins over company membership', function () {
    $user = User::factory()->create();
    $user->assignRole('admin');
    $user->companies()->attach(Company::factory()->create(), ['role' => 'owner', 'is_primary' => true]);

    $this->actingAs($user, 'sanctum')->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.role', 'staff')
        ->assertJsonPath('data.roles', ['admin'])
        ->assertJsonPath('data.capabilities', ['admin.access']);
});

/* -------------------------------------------------- supplier registration */

it('registers a supplier with a company and returns role: supplier', function () {
    $response = $this->postJson('/api/v1/auth/register', [
        'terms_accepted' => true,
        'account_type' => 'supplier',
        'name' => 'Sam Supplier',
        'email' => 'sam@example.com',
        'password' => 'correct-horse-battery-staple',
        'company_name' => 'Sam Timber Co',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.user.role', 'supplier')
        ->assertJsonPath('data.user.company.name', 'Sam Timber Co')
        ->assertJsonPath('data.user.company.role', 'owner');

    $user = User::whereEmail('sam@example.com')->firstOrFail();
    expect($user->companies()->exists())->toBeTrue();
});

it('rejects supplier registration missing the required company fields', function () {
    $this->postJson('/api/v1/auth/register', [
        'terms_accepted' => true,
        'account_type' => 'supplier',
        'name' => 'No Company',
        'email' => 'nocompany@example.com',
        'password' => 'correct-horse-battery-staple',
    ])->assertStatus(422)->assertJsonValidationErrors('company_name', 'error.details');
});

it('rejects an invalid account_type with a 422', function () {
    $this->postJson('/api/v1/auth/register', [
        'terms_accepted' => true,
        'account_type' => 'not-a-real-type',
        'name' => 'Bad Type',
        'email' => 'badtype@example.com',
        'password' => 'correct-horse-battery-staple',
    ])->assertStatus(422)->assertJsonValidationErrors('account_type', 'error.details');
});

it('registers a logistics_partner (transport) account with a company and returns company.type: logistics', function () {
    $response = $this->postJson('/api/v1/auth/register', [
        'terms_accepted' => true,
        'account_type' => 'logistics_partner',
        'name' => 'Tina Transport',
        'email' => 'tina@example.com',
        'password' => 'correct-horse-battery-staple',
        'company_name' => 'Tina Haulage Ltd',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.user.role', 'supplier')
        ->assertJsonPath('data.user.company.name', 'Tina Haulage Ltd')
        ->assertJsonPath('data.user.company.type', 'logistics');

    $user = User::whereEmail('tina@example.com')->firstOrFail();
    expect($user->companies()->exists())->toBeTrue();
});

it('accepts every RegisterAccount account type the web signup flow supports', function () {
    config(['timber.signup.carbon_enabled' => true]);
    $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);

    foreach (['buyer', 'supplier', 'processor', 'artisan', 'carbon_developer', 'carbon_buyer', 'logistics_partner'] as $i => $type) {
        $payload = [
            'account_type' => $type,
            'terms_accepted' => true,
            'name' => "Type Test {$i}",
            'email' => "type-test-{$i}@example.com",
            'password' => 'correct-horse-battery-staple',
        ];

        if (in_array($type, \App\Actions\Auth\RegisterAccount::companyFormingTypes(), true)) {
            $payload['company_name'] = "Type Test Co {$i}";
        }

        $this->postJson('/api/v1/auth/register', $payload)
            ->assertCreated();
    }
});

it('rejects a duplicate email with a 422', function () {
    User::factory()->create(['email' => 'taken@example.com']);

    $this->postJson('/api/v1/auth/register', [
        'terms_accepted' => true,
        'name' => 'Someone Else',
        'email' => 'taken@example.com',
        'password' => 'correct-horse-battery-staple',
    ])->assertStatus(422)->assertJsonValidationErrors('email', 'error.details');
});

it('rejects a weak password with a 422', function () {
    $this->postJson('/api/v1/auth/register', [
        'terms_accepted' => true,
        'name' => 'Weak Password',
        'email' => 'weak@example.com',
        'password' => 'abc',
    ])->assertStatus(422)->assertJsonValidationErrors('password', 'error.details');
});

/* ---------------------------------------------------------------- login */

it('logs a buyer in and issues a token', function () {
    User::factory()->create(['email' => 'buyer@example.com', 'password' => 'correct-horse-battery-staple']);

    $this->postJson('/api/v1/auth/login', [
        'email' => 'buyer@example.com',
        'password' => 'correct-horse-battery-staple',
    ])->assertOk()->assertJsonStructure(['data' => ['token', 'user']]);
});

it('gives the same generic failure whether the address exists or not', function () {
    User::factory()->create(['email' => 'real@example.com', 'password' => 'correct-horse-battery-staple']);

    $wrongPassword = $this->postJson('/api/v1/auth/login', [
        'email' => 'real@example.com',
        'password' => 'not-the-password',
    ])->assertStatus(422);

    $noSuchUser = $this->postJson('/api/v1/auth/login', [
        'email' => 'ghost@example.com',
        'password' => 'not-the-password',
    ])->assertStatus(422);

    expect($noSuchUser->json('error.details'))->toBe($wrongPassword->json('error.details'))
        ->and($noSuchUser->json('error.message'))->toBe($wrongPassword->json('error.message'))
        // Nothing in either body hints at which side failed.
        ->and(json_encode($noSuchUser->json()))->not->toContain('exist');
});

/* --------------------------------------------------------------- tokens */

it('revokes only the current token on logout and rejects it afterwards', function () {
    $user = User::factory()->create(['email' => 'multi@example.com', 'password' => 'correct-horse-battery-staple']);

    $phone = $this->postJson('/api/v1/auth/login', [
        'email' => 'multi@example.com', 'password' => 'correct-horse-battery-staple', 'device_name' => 'phone',
    ])->json('data.token');

    $tablet = $this->postJson('/api/v1/auth/login', [
        'email' => 'multi@example.com', 'password' => 'correct-horse-battery-staple', 'device_name' => 'tablet',
    ])->json('data.token');

    $this->withToken($phone)->postJson('/api/v1/auth/logout')->assertNoContent();

    // Revoked: gone from the database and refused at the door.
    expect(PersonalAccessToken::where('tokenable_id', $user->id)->count())->toBe(1);

    // The test kernel keeps one application instance across requests, so the
    // sanctum guard would hand back the user it already resolved. A real client
    // gets a fresh container per request; this reproduces that.
    $this->app['auth']->forgetGuards();

    $this->withToken($phone)->getJson('/api/v1/auth/me')->assertUnauthorized();

    $this->app['auth']->forgetGuards();

    $this->withToken($tablet)->getJson('/api/v1/auth/me')->assertOk();
});

it('refuses an unauthenticated call to a protected endpoint', function () {
    $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    $this->getJson('/api/v1/rfqs')->assertUnauthorized();
});

it('deletes the given device token in the same request as logout', function () {
    $user = App\Models\User::factory()->create(['email' => 'signout@example.com', 'password' => 'correct-horse-battery-staple']);
    App\Models\DeviceToken::factory()->create([
        'user_id' => $user->getKey(),
        'expo_push_token' => 'ExponentPushToken-signout',
    ]);

    $token = $this->postJson('/api/v1/auth/login', [
        'email' => 'signout@example.com', 'password' => 'correct-horse-battery-staple',
    ])->json('data.token');

    $this->withToken($token)
        ->postJson('/api/v1/auth/logout', ['expo_push_token' => 'ExponentPushToken-signout'])
        ->assertNoContent();

    expect(App\Models\DeviceToken::where('expo_push_token', 'ExponentPushToken-signout')->exists())->toBeFalse();
});

it('logs out normally when no expo_push_token is given (regression)', function () {
    $user = App\Models\User::factory()->create(['email' => 'signout2@example.com', 'password' => 'correct-horse-battery-staple']);
    App\Models\DeviceToken::factory()->create([
        'user_id' => $user->getKey(),
        'expo_push_token' => 'ExponentPushToken-untouched',
    ]);

    $token = $this->postJson('/api/v1/auth/login', [
        'email' => 'signout2@example.com', 'password' => 'correct-horse-battery-staple',
    ])->json('data.token');

    $this->withToken($token)
        ->postJson('/api/v1/auth/logout')
        ->assertNoContent();

    expect(App\Models\DeviceToken::where('expo_push_token', 'ExponentPushToken-untouched')->exists())->toBeTrue();
});

/* ------------------------------------------------------------- throttle */

it('throttles repeated login attempts', function () {
    foreach (range(1, 5) as $ignored) {
        $this->postJson('/api/v1/auth/login', [
            'email' => 'grind@example.com', 'password' => 'wrong-password',
        ])->assertStatus(422);
    }

    $this->postJson('/api/v1/auth/login', [
        'email' => 'grind@example.com', 'password' => 'wrong-password',
    ])->assertStatus(429);
});

it('throttles repeated registrations from one host', function () {
    foreach (range(1, 5) as $i) {
        $this->postJson('/api/v1/auth/register', [
        'terms_accepted' => true,
            'name' => "Buyer {$i}",
            'email' => "buyer{$i}@example.com",
            'password' => 'correct-horse-battery-staple',
        ])->assertCreated();
    }

    $this->postJson('/api/v1/auth/register', [
        'terms_accepted' => true,
        'name' => 'One Too Many',
        'email' => 'toomany@example.com',
        'password' => 'correct-horse-battery-staple',
    ])->assertStatus(429);
});

/* ---------------------------------------------------- buyer-only surface */

it('keeps supplier and staff accounts out of the buyer commerce endpoints', function () {
    $supplier = User::factory()->create();
    $supplier->companies()->attach(Company::factory()->create(), ['role' => 'owner', 'is_primary' => true]);

    $this->actingAs($supplier, 'sanctum')->getJson('/api/v1/rfqs')->assertForbidden();

    $staff = User::factory()->create();
    $staff->assignRole('admin');

    $this->actingAs($staff, 'sanctum')->getJson('/api/v1/rfqs')->assertForbidden();
});

it('lets a supplier reach the shared routes (products/search/dashboard) despite being blocked from buyer-only ones', function () {
    $supplier = User::factory()->create();
    $supplier->companies()->attach(Company::factory()->create(), ['role' => 'owner', 'is_primary' => true]);

    $this->actingAs($supplier, 'sanctum')->getJson('/api/v1/products')->assertOk();
    $this->actingAs($supplier, 'sanctum')->getJson('/api/v1/search?q=sapele')->assertOk();
    $this->actingAs($supplier, 'sanctum')->getJson('/api/v1/dashboard')->assertOk();

    // Still not a buyer.
    $this->actingAs($supplier, 'sanctum')->getJson('/api/v1/rfqs')->assertForbidden();
});

it('still lets a buyer reach every buyer-only route (regression)', function () {
    $buyer = User::factory()->create();

    $this->actingAs($buyer, 'sanctum')->getJson('/api/v1/rfqs')->assertOk();
    $this->actingAs($buyer, 'sanctum')->getJson('/api/v1/orders')->assertOk();
    $this->actingAs($buyer, 'sanctum')->getJson('/api/v1/dashboard')->assertOk();
});

it('rejects carbon account types with a clear 422 while carbon signup is disabled', function (string $type) {
    config(['timber.signup.carbon_enabled' => false]);
    $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);

    $this->postJson('/api/v1/auth/register', [
        'account_type' => $type,
        'terms_accepted' => true,
        'name' => 'Carbon Tester',
        'email' => "carbon-{$type}@example.com",
        'password' => 'correct-horse-battery-staple',
        'company_name' => 'Carbon Co',
    ])->assertStatus(422)
        ->assertJsonValidationErrors('account_type', 'error.details')
        ->assertJsonFragment(['Carbon accounts are coming soon and cannot be registered yet.']);

    expect(\App\Models\User::where('email', "carbon-{$type}@example.com")->exists())->toBeFalse();
})->with(['carbon_developer', 'carbon_buyer']);

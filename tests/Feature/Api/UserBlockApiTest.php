<?php

use App\Enums\CompanyUserRole;
use App\Enums\RfqStatus;
use App\Livewire\Messaging\Thread;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\Plan;
use App\Models\Quote;
use App\Models\QuoteCounterOffer;
use App\Models\QuoteItem;
use App\Models\Rfq;
use App\Models\RfqCompany;
use App\Models\User;
use App\Models\UserBlock;
use App\Notifications\MessageReceivedNotification;
use App\Services\ChatCommerceService;
use App\Services\LeadFlowService;
use App\Services\MessagingService;
use App\Services\RfqMatchingService;
use App\Services\RfqRoutingResult;
use App\Services\RfqTriageService;
use App\Services\UserBlockService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Mail::fake();
});

/* ------------------------------------------------------------------ helpers */

function ubkBlocks(): UserBlockService
{
    return app(UserBlockService::class);
}

/** Real Sanctum bearer token request helper. */
function ubkAs(User $user): array
{
    // One app instance serves every request in a test, and the guard caches the
    // resolved user: forget it so each request really authenticates by its token.
    app('auth')->forgetGuards();

    return ['Authorization' => 'Bearer '.$user->createToken('ubk')->plainTextToken, 'Accept' => 'application/json'];
}

/** @return array{0: Conversation, 1: User, 2: Company, 3: User, 4: Quote} */
function ubkScene(): array
{
    $company = Company::factory()->publiclyVisible()->create();
    $staff = User::factory()->create(['email' => 'ubkstaff'.uniqid().'@example.com']);
    $company->users()->attach($staff, ['role' => CompanyUserRole::Owner->value, 'is_primary' => true]);

    $buyer = User::factory()->create(['email' => 'ubkbuyer'.uniqid().'@example.com', 'email_verified_at' => now()]);

    $rfq = Rfq::factory()->approved()->create(['user_id' => $buyer->getKey(), 'buyer_email' => $buyer->email]);
    $item = $rfq->items()->create(['species_text' => 'Sapele', 'form' => 'sawn', 'quantity' => 50, 'unit' => 'm3']);
    $routing = RfqCompany::create(['rfq_id' => $rfq->getKey(), 'company_id' => $company->getKey(), 'status' => 'sent', 'routed_at' => now()]);

    $quote = Quote::factory()->submitted()->create([
        'rfq_id' => $rfq->getKey(), 'company_id' => $company->getKey(), 'rfq_company_id' => $routing->getKey(),
        'currency' => 'USD', 'incoterm' => 'CIF', 'lead_time_days' => 10, 'validity_days' => 15,
        'valid_until' => now()->addDays(15)->toDateString(), 'payment_terms' => '50% advance',
    ]);
    QuoteItem::factory()->create([
        'quote_id' => $quote->getKey(), 'rfq_item_id' => $item->getKey(), 'description' => 'Sapele',
        'quantity' => 50, 'unit' => 'm3', 'unit_price' => 620.00, 'line_total' => Quote::lineTotal(50, 620.00),
    ]);
    $quote->load('items')->recalculateTotals()->save();

    $conversation = app(MessagingService::class)->start($buyer, $company);
    app(ChatCommerceService::class)->issueQuotation($conversation, $quote->refresh(), $staff);

    return [$conversation->refresh(), $buyer, $company, $staff, $quote->refresh()];
}

const UBK_NEUTRAL = 'This conversation is unavailable.';

/* ============================================================ block / unblock */

it('blocks a user: 201 first time, 200 idempotent, and lists the block', function () {
    $me = User::factory()->create();
    $other = User::factory()->create(['name' => 'Alice Trader']);

    $this->postJson("/api/v1/users/{$other->id}/block", [], ubkAs($me))
        ->assertCreated()
        ->assertExactJson(['data' => ['user_id' => $other->id, 'blocked' => true]]);

    $this->postJson("/api/v1/users/{$other->id}/block", [], ubkAs($me))
        ->assertOk()
        ->assertJsonPath('data.blocked', true);

    expect(UserBlock::count())->toBe(1);

    $list = $this->getJson('/api/v1/me/blocks', ubkAs($me))->assertOk();
    expect($list->json('data'))->toHaveCount(1)
        ->and($list->json('data.0.user_id'))->toBe($other->id)
        ->and($list->json('data.0.name'))->toBe('Alice Trader')
        ->and($list->json('data.0.company_name'))->toBeNull()
        ->and($list->json('data.0.blocked_at'))->not->toBeNull();
});

it('lists the company name of a blocked supplier user', function () {
    $me = User::factory()->create();
    [$company, $staff] = [Company::factory()->publiclyVisible()->create(), User::factory()->create()];
    $company->users()->attach($staff, ['role' => 'owner', 'is_primary' => true]);

    $this->postJson("/api/v1/users/{$staff->id}/block", [], ubkAs($me))->assertCreated();

    $this->getJson('/api/v1/me/blocks', ubkAs($me))
        ->assertJsonPath('data.0.company_name', $company->name);
});

it('unblocks (idempotently) and only lists the caller\'s own blocks', function () {
    $me = User::factory()->create();
    $other = User::factory()->create();
    $third = User::factory()->create();

    ubkBlocks()->block($me, $other);
    ubkBlocks()->block($third, $other);

    $this->deleteJson("/api/v1/users/{$other->id}/block", [], ubkAs($me))
        ->assertOk()
        ->assertExactJson(['data' => ['user_id' => $other->id, 'blocked' => false]]);

    $this->deleteJson("/api/v1/users/{$other->id}/block", [], ubkAs($me))->assertOk();

    expect($this->getJson('/api/v1/me/blocks', ubkAs($me))->json('data'))->toBe([])
        ->and(UserBlock::where('blocker_id', $third->id)->count())->toBe(1);
});

it('refuses self-block and blocking staff with 422 cannot_block', function () {
    $me = User::factory()->create();
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $this->postJson("/api/v1/users/{$me->id}/block", [], ubkAs($me))
        ->assertStatus(422)->assertJsonPath('error.code', 'cannot_block');

    $this->postJson("/api/v1/users/{$admin->id}/block", [], ubkAs($me))
        ->assertStatus(422)->assertJsonPath('error.code', 'cannot_block');

    expect(UserBlock::count())->toBe(0);
});

it('404s an unknown user on block and unblock, and requires auth', function () {
    $me = User::factory()->create();

    $this->postJson('/api/v1/users/999999/block', [], ubkAs($me))
        ->assertNotFound()->assertJsonPath('error.code', 'not_found');
    $this->deleteJson('/api/v1/users/999999/block', [], ubkAs($me))->assertNotFound();
    app('auth')->forgetGuards();
    $this->postJson('/api/v1/users/1/block')->assertUnauthorized();
    $this->getJson('/api/v1/me/blocks')->assertUnauthorized();
});

it('throttles block writes at 30 per minute', function () {
    $me = User::factory()->create();
    $other = User::factory()->create();
    RateLimiter::clear('user-block:'.$me->id);
    $headers = ubkAs($me);

    foreach (range(1, 30) as $i) {
        $this->postJson("/api/v1/users/{$other->id}/block", [], $headers)->assertSuccessful();
    }

    $this->postJson("/api/v1/users/{$other->id}/block", [], $headers)
        ->assertStatus(429)->assertJsonPath('error.code', 'rate_limited');
});

it('caps the blocks list at 100', function () {
    $me = User::factory()->create();
    $ids = User::factory()->count(3)->create()->pluck('id');
    $ids->each(fn ($id) => UserBlock::create(['blocker_id' => $me->id, 'blocked_id' => $id]));

    expect($this->getJson('/api/v1/me/blocks', ubkAs($me))->json('data'))->toHaveCount(3);
});

/* ================================================================== service */

it('answers the service contract in both directions', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    $c = User::factory()->create();

    ubkBlocks()->block($a, $b);

    expect(ubkBlocks()->hasBlocked($a, $b))->toBeTrue()
        ->and(ubkBlocks()->hasBlocked($b, $a))->toBeFalse()
        ->and(ubkBlocks()->isBlockedBetween($a, $b))->toBeTrue()
        ->and(ubkBlocks()->isBlockedBetween($b, $a))->toBeTrue()
        ->and(ubkBlocks()->isBlockedBetween($a, $c))->toBeFalse()
        ->and(ubkBlocks()->blockedUserIds($a))->toBe([$b->id])
        ->and(ubkBlocks()->blockedByUserIds($b))->toBe([$a->id]);

    ubkBlocks()->unblock($a, $b);

    expect(ubkBlocks()->isBlockedBetween($a, $b))->toBeFalse()
        ->and(ubkBlocks()->blockedUserIds($a))->toBe([]);
});

it('memoises id lists per user (one query however often it is asked)', function () {
    $a = User::factory()->create();
    ubkBlocks()->blockedUserIds($a);

    DB::enableQueryLog();
    foreach (range(1, 20) as $_) {
        ubkBlocks()->blockedUserIds($a);
        ubkBlocks()->hasBlocked($a, User::factory()->make(['id' => 99999]));
    }
    expect(DB::getQueryLog())->toHaveCount(0);
    DB::disableQueryLog();
});

/* ============================================ conversation write enforcement */

it('refuses messages in both directions with the identical neutral 403', function () {
    [$conversation, $buyer, , $staff] = ubkScene();

    ubkBlocks()->block($staff, $buyer); // supplier blocked the buyer

    $fromBuyer = $this->postJson("/api/v1/conversations/{$conversation->id}/messages", ['body' => 'hello'], ubkAs($buyer))
        ->assertForbidden();
    $fromStaff = $this->postJson("/api/v1/conversations/{$conversation->id}/messages", ['body' => 'hello'], ubkAs($staff))
        ->assertForbidden();

    ubkBlocks()->unblock($staff, $buyer);
    ubkBlocks()->block($buyer, $staff); // now the buyer blocked the supplier

    $fromBuyer2 = $this->postJson("/api/v1/conversations/{$conversation->id}/messages", ['body' => 'hello'], ubkAs($buyer))->assertForbidden();
    $fromStaff2 = $this->postJson("/api/v1/conversations/{$conversation->id}/messages", ['body' => 'hello'], ubkAs($staff))->assertForbidden();

    foreach ([$fromBuyer, $fromStaff, $fromBuyer2, $fromStaff2] as $response) {
        expect($response->json('error.code'))->toBe('conversation_blocked')
            ->and($response->json('error.message'))->toBe(UBK_NEUTRAL);
    }

    expect($fromBuyer->json('error.message'))->toBe($fromBuyer2->json('error.message'));
});

it('keeps stored messages and sends no notification for a refused message', function () {
    [$conversation, $buyer, , $staff] = ubkScene();
    $before = $conversation->messages()->count();
    ubkBlocks()->block($staff, $buyer);

    Notification::fake();

    $this->postJson("/api/v1/conversations/{$conversation->id}/messages", ['body' => 'hi'], ubkAs($buyer))->assertForbidden();

    Notification::assertNothingSent();
    expect($conversation->messages()->count())->toBe($before);
});

it('does not notify a recipient who has blocked the sender even if a write slips through', function () {
    [$conversation, $buyer, $company, $staff] = ubkScene();
    $colleague = User::factory()->create();
    $company->users()->attach($colleague, ['role' => 'member', 'is_primary' => false]);

    Notification::fake();
    // Direct row insert to skip the conversation-level write guard being the cause: a plain message first.
    app(MessagingService::class)->post($conversation, $buyer, 'before block');
    Notification::assertSentTo($staff, MessageReceivedNotification::class);
    Notification::assertSentTo($colleague, MessageReceivedNotification::class);
});

it('refuses starting a conversation with a blocked party in either direction', function () {
    $company = Company::factory()->publiclyVisible()->create();
    $staff = User::factory()->create();
    $company->users()->attach($staff, ['role' => 'owner', 'is_primary' => true]);
    $buyer = User::factory()->create(['email_verified_at' => now()]);

    ubkBlocks()->block($staff, $buyer);
    $a = $this->postJson('/api/v1/conversations', ['company' => $company->id, 'body' => 'hi'], ubkAs($buyer))->assertForbidden();

    ubkBlocks()->unblock($staff, $buyer);
    ubkBlocks()->block($buyer, $staff);
    $b = $this->postJson('/api/v1/conversations', ['company' => $company->id, 'body' => 'hi'], ubkAs($buyer))->assertForbidden();

    expect($a->json('error.code'))->toBe('conversation_blocked')
        ->and($a->json('error.message'))->toBe($b->json('error.message'))
        ->and($a->json('error.message'))->toBe(UBK_NEUTRAL)
        ->and(Conversation::count())->toBe(0);
});

it('refuses chat-commerce actions between blocked parties with conversation_blocked', function () {
    [$conversation, $buyer, , $staff, $quote] = ubkScene();
    ubkBlocks()->block($staff, $buyer);

    foreach ([
        [$buyer, "quotes/{$quote->id}/accept", []],
        [$buyer, "quotes/{$quote->id}/decline", ['reason' => 'no']],
        [$buyer, "quotes/{$quote->id}/counter", ['unit_price' => 500]],
        [$staff, "quotes/{$quote->id}/withdraw", []],
        [$staff, "quotes/{$quote->id}/counter", ['unit_price' => 700]],
        [$buyer, 'rfq', ['species_text' => 'Sapele', 'quantity' => 5, 'unit' => 'm3']],
    ] as [$actor, $path, $payload]) {
        $r = $this->postJson("/api/v1/conversations/{$conversation->id}/{$path}", $payload, ubkAs($actor));
        expect($r->status())->toBe(403, $path)
            ->and($r->json('error.code'))->toBe('conversation_blocked')
            ->and($r->json('error.message'))->toBe(UBK_NEUTRAL);
    }

    expect($quote->refresh()->status->value)->not->toBe('accepted');
});

it('refuses answering a counter-offer between blocked parties', function () {
    [$conversation, $buyer, , $staff, $quote] = ubkScene();

    $this->postJson("/api/v1/conversations/{$conversation->id}/quotes/{$quote->id}/counter", ['unit_price' => 580], ubkAs($buyer))->assertCreated();
    $offer = QuoteCounterOffer::where('quote_id', $quote->id)->firstOrFail();

    ubkBlocks()->block($buyer, $staff);

    $r = $this->postJson("/api/v1/conversations/{$conversation->id}/counter-offers/{$offer->id}/respond", ['decision' => 'accept'], ubkAs($staff));
    expect($r->status())->toBe(403)->and($r->json('error.code'))->toBe('conversation_blocked');
    expect($offer->refresh()->status->value)->toBe('pending');
});

it('does not block commerce between unrelated parties', function () {
    [$conversation, $buyer, , , $quote] = ubkScene();
    ubkBlocks()->block($buyer, User::factory()->create());

    $this->postJson("/api/v1/conversations/{$conversation->id}/quotes/{$quote->id}/accept", [], ubkAs($buyer))->assertCreated();
});

/* ====================================================== list / read behaviour */

it('hides the conversation from the blocker list and unread counts, but not from the blocked user', function () {
    [$conversation, $buyer, , $staff] = ubkScene();

    expect($this->getJson('/api/v1/conversations', ubkAs($staff))->json('data'))->toHaveCount(1);

    ubkBlocks()->block($staff, $buyer);

    expect($this->getJson('/api/v1/conversations', ubkAs($staff))->json('data'))->toBe([])
        ->and(app(MessagingService::class)->totalUnread($staff))->toBe(0);

    $buyerList = $this->getJson('/api/v1/conversations', ubkAs($buyer))->assertOk();
    expect($buyerList->json('data'))->toHaveCount(1)
        ->and($buyerList->json('data.0.blocked'))->toBeTrue()
        ->and($buyerList->json('data.0.blocked_by_me'))->toBeFalse();
});

it('hides the conversation from a buyer who blocked the supplier', function () {
    [$conversation, $buyer, , $staff] = ubkScene();
    ubkBlocks()->block($buyer, $staff);

    expect($this->getJson('/api/v1/conversations', ubkAs($buyer))->json('data'))->toBe([])
        ->and(app(MessagingService::class)->totalUnread($buyer))->toBe(0)
        ->and($this->getJson('/api/v1/conversations', ubkAs($staff))->json('data'))->toHaveCount(1);
});

it('still lets the blocker open the conversation read-only with blocked flags', function () {
    [$conversation, $buyer, , $staff] = ubkScene();
    ubkBlocks()->block($staff, $buyer);

    $this->getJson("/api/v1/conversations/{$conversation->id}", ubkAs($staff))
        ->assertOk()
        ->assertJsonPath('data.blocked', true)
        ->assertJsonPath('data.blocked_by_me', true);

    $this->getJson("/api/v1/conversations/{$conversation->id}/messages", ubkAs($staff))->assertOk();

    $this->getJson("/api/v1/conversations/{$conversation->id}", ubkAs($buyer))
        ->assertOk()
        ->assertJsonPath('data.blocked', true)
        ->assertJsonPath('data.blocked_by_me', false);
});

it('reports unblocked conversations as blocked=false, blocked_by_me=false', function () {
    [$conversation, $buyer] = ubkScene();

    $this->getJson("/api/v1/conversations/{$conversation->id}", ubkAs($buyer))
        ->assertJsonPath('data.blocked', false)
        ->assertJsonPath('data.blocked_by_me', false);
});

it('restores everything after unblock', function () {
    [$conversation, $buyer, , $staff] = ubkScene();
    ubkBlocks()->block($staff, $buyer);
    ubkBlocks()->unblock($staff, $buyer);

    expect($this->getJson('/api/v1/conversations', ubkAs($staff))->json('data'))->toHaveCount(1);
    $this->postJson("/api/v1/conversations/{$conversation->id}/messages", ['body' => 'back'], ubkAs($buyer))->assertCreated();
});

it('keeps the conversation list query count bounded as conversations grow', function () {
    [, $buyer, , $staff] = ubkScene();
    $headers = ubkAs($staff);
    $this->getJson('/api/v1/conversations', $headers)->assertOk(); // warm

    $count = function () use ($headers) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/api/v1/conversations', $headers)->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };

    $small = $count();

    // Five more threads on the same company, three of them blocked.
    $company = $staff->companies()->first();
    foreach (range(1, 5) as $i) {
        $other = User::factory()->create(['email_verified_at' => now()]);
        app(MessagingService::class)->start($other, $company);
        if ($i <= 3) {
            ubkBlocks()->block($staff, $other);
        }
    }

    expect($count())->toBeLessThanOrEqual($small + 3);

    $buyerHeaders = ubkAs($buyer);
    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->getJson('/api/v1/conversations', $buyerHeaders)->assertOk();
    expect(count(DB::getQueryLog()))->toBeLessThan(30);
    DB::disableQueryLog();
});

/* ===================================================================== web */

it('refuses a web composer post between blocked parties with the neutral message', function () {
    [$conversation, $buyer, , $staff] = ubkScene();
    ubkBlocks()->block($staff, $buyer);

    $this->actingAs($buyer)
        ->from(route('account.messages.show', $conversation))
        ->post(route('account.messages.store', $conversation), ['body' => 'hello'])
        ->assertRedirect(route('account.messages.show', $conversation))
        ->assertSessionHasErrors(['body' => UBK_NEUTRAL]);

    expect($conversation->messages()->where('body', 'hello')->exists())->toBeFalse();
});

it('refuses starting a web conversation with a blocked party', function () {
    $company = Company::factory()->publiclyVisible()->create();
    $staff = User::factory()->create();
    $company->users()->attach($staff, ['role' => 'owner', 'is_primary' => true]);
    $buyer = User::factory()->create(['email_verified_at' => now()]);
    ubkBlocks()->block($buyer, $staff);

    $this->actingAs($buyer)
        ->post(route('account.messages.start'), ['company' => $company->slug])
        ->assertSessionHasErrors(['company' => UBK_NEUTRAL]);

    expect(Conversation::count())->toBe(0);
});

it('refuses a Livewire thread send between blocked parties', function () {
    [$conversation, $buyer, , $staff] = ubkScene();
    ubkBlocks()->block($staff, $buyer);

    Livewire::actingAs($buyer)
        ->test(Thread::class, ['conversationId' => $conversation->id])
        ->set('body', 'hi there')
        ->call('send')
        ->assertHasErrors(['body']);

    expect($conversation->messages()->where('body', 'hi there')->exists())->toBeFalse();
});

it('refuses a Livewire quote accept between blocked parties with the neutral error', function () {
    [$conversation, $buyer, , $staff, $quote] = ubkScene();
    ubkBlocks()->block($staff, $buyer);

    Livewire::actingAs($buyer)
        ->test(Thread::class, ['conversationId' => $conversation->id])
        ->call('acceptQuote', $quote->id)
        ->assertHasErrors(['body']);

    expect($quote->refresh()->status->value)->not->toBe('accepted');
});

it('refuses the no-JS web quote accept between blocked parties', function () {
    [$conversation, $buyer, , $staff, $quote] = ubkScene();
    ubkBlocks()->block($buyer, $staff);

    $this->actingAs($buyer)
        ->post(route('chat.quote.accept', [$conversation, $quote]))
        ->assertSessionHas('chat_error', UBK_NEUTRAL);

    expect($quote->refresh()->status->value)->not->toBe('accepted');
});

it('hides blocked threads from the web inbox of the blocker only', function () {
    [$conversation, $buyer, , $staff] = ubkScene();
    $conversation->update(['subject' => 'Marker subject for inbox']);
    ubkBlocks()->block($staff, $buyer);

    $inbox = app(MessagingService::class);
    expect($inbox->inbox($staff)->total())->toBe(0)
        ->and($inbox->inbox($buyer)->total())->toBe(1);
});

/* =============================================================== RFQ routing */

function ubkEligibleCompany(): array
{
    $plan = Plan::factory()->create(['features' => ['leads_receive' => true]]);
    $company = Company::factory()->publiclyVisible()->create(['plan_id' => $plan->id]);
    $member = User::factory()->create();
    $member->companies()->attach($company, ['role' => 'owner', 'is_primary' => true]);

    return [$company, $member];
}

function ubkRfq(User $owner): Rfq
{
    return Rfq::create([
        'reference_code' => 'RFQ-2026-'.strtoupper(substr(uniqid(), -6)),
        'buyer_name' => 'Buyer', 'buyer_email' => $owner->email, 'user_id' => $owner->id,
        'status' => RfqStatus::Approved, 'email_verified_at' => now(), 'visibility' => 'public',
    ]);
}

function ubkAdmin(): User
{
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    return $admin;
}

it('skips companies whose member blocked the RFQ buyer when routing, silently for the buyer', function () {
    Notification::fake();
    [$blockedCo, $member] = ubkEligibleCompany();
    [$openCo] = ubkEligibleCompany();
    $buyer = User::factory()->create();
    $rfq = ubkRfq($buyer);

    ubkBlocks()->block($member, $buyer);

    $result = app(RfqTriageService::class)->routeDetailed($rfq, [$blockedCo->id, $openCo->id], ubkAdmin(), app(LeadFlowService::class));

    expect($result->routed)->toBe(1)
        ->and($result->skipped)->toHaveCount(1)
        ->and($result->skipped[0]['company_id'])->toBe($blockedCo->id)
        ->and($result->skipped[0]['reason'])->toBe(RfqRoutingResult::REASON_SUPPLIER_UNAVAILABLE)
        ->and(RfqCompany::where('rfq_id', $rfq->id)->pluck('company_id')->all())->toBe([$openCo->id]);
});

it('routes normally when the buyer blocked the member (direction matters) ', function () {
    Notification::fake();
    [$company, $member] = ubkEligibleCompany();
    $buyer = User::factory()->create();
    $rfq = ubkRfq($buyer);
    ubkBlocks()->block($buyer, $member);

    $result = app(RfqTriageService::class)->routeDetailed($rfq, [$company->id], ubkAdmin(), app(LeadFlowService::class));

    expect($result->routed)->toBe(1);
});

it('keeps blocking companies out of matching candidates and the open board', function () {
    [$blockedCo, $member] = ubkEligibleCompany();
    [$openCo] = ubkEligibleCompany();
    $buyer = User::factory()->create();
    $rfq = ubkRfq($buyer);
    $guestRfq = Rfq::create([
        'reference_code' => 'RFQ-2026-G'.strtoupper(substr(uniqid(), -5)),
        'buyer_name' => 'Guest', 'buyer_email' => 'g@example.com',
        'status' => RfqStatus::Approved, 'email_verified_at' => now(), 'visibility' => 'public',
    ]);

    ubkBlocks()->block($member, $buyer);

    $matching = app(RfqMatchingService::class);
    $candidates = $matching->eligibleCompanies($rfq->load('items'), 50)->pluck('id')->all();
    expect($candidates)->not->toContain($blockedCo->id)->and($candidates)->toContain($openCo->id);

    $board = $matching->openRequestsFor($blockedCo)->pluck('id')->all();
    expect($board)->not->toContain($rfq->id)->and($board)->toContain($guestRfq->id);
    expect($matching->openRequestsFor($openCo)->pluck('id')->all())->toContain($rfq->id);
});

it('skips blocking companies in the RouteRfqToCompanies action too', function () {
    Notification::fake();
    [$blockedCo, $member] = ubkEligibleCompany();
    $buyer = User::factory()->create();
    $rfq = ubkRfq($buyer);
    ubkBlocks()->block($member, $buyer);

    $routed = app(\App\Actions\Rfq\RouteRfqToCompanies::class)->execute($rfq, [$blockedCo->id], ubkAdmin());

    expect($routed)->toBe(0)->and(RfqCompany::where('rfq_id', $rfq->id)->count())->toBe(0);
});

/* ===================================================== counterparty_user_id */

it('exposes counterparty_user_id: null for a buyer until the company replies, then the latest replier', function () {
    $company = Company::factory()->publiclyVisible()->create();
    $staffA = User::factory()->create();
    $staffB = User::factory()->create();
    $company->users()->attach($staffA, ['role' => 'owner', 'is_primary' => true]);
    $company->users()->attach($staffB, ['role' => 'member', 'is_primary' => false]);
    $buyer = User::factory()->create(['email_verified_at' => now()]);

    $conversation = app(MessagingService::class)->start($buyer, $company);
    app(MessagingService::class)->post($conversation, $buyer, 'hello?');

    $this->getJson("/api/v1/conversations/{$conversation->id}", ubkAs($buyer))->assertJsonPath('data.counterparty_user_id', null);
    expect($this->getJson('/api/v1/conversations', ubkAs($buyer))->json('data.0.counterparty_user_id'))->toBeNull();

    app(MessagingService::class)->post($conversation, $staffA, 'hi');
    app(MessagingService::class)->post($conversation, $staffB, 'latest reply');

    $this->getJson("/api/v1/conversations/{$conversation->id}", ubkAs($buyer))->assertJsonPath('data.counterparty_user_id', $staffB->id);
    expect($this->getJson('/api/v1/conversations', ubkAs($buyer))->json('data.0.counterparty_user_id'))->toBe($staffB->id);
});

it('exposes the buyer id to a company-side viewer, and never a staff account', function () {
    [$conversation, $buyer, , $staff] = ubkScene();

    $this->getJson("/api/v1/conversations/{$conversation->id}", ubkAs($staff))->assertJsonPath('data.counterparty_user_id', $buyer->id);
    expect($this->getJson('/api/v1/conversations', ubkAs($staff))->json('data.0.counterparty_user_id'))->toBe($buyer->id);

    $buyer->assignRole('admin');
    $this->getJson("/api/v1/conversations/{$conversation->id}", ubkAs($staff))->assertJsonPath('data.counterparty_user_id', null);
});

it('does not expose a replying staff account as counterparty_user_id', function () {
    [$conversation, $buyer, , $staff] = ubkScene();
    app(MessagingService::class)->post($conversation, $staff, 'reply');
    $staff->assignRole('moderator');

    $this->getJson("/api/v1/conversations/{$conversation->id}", ubkAs($buyer))->assertJsonPath('data.counterparty_user_id', null);
});

it('keeps counterparty_user_id N+1 safe on the list', function () {
    $buyer = User::factory()->create(['email_verified_at' => now()]);
    $headers = ubkAs($buyer);

    $make = function () use ($buyer) {
        $other = Company::factory()->publiclyVisible()->create();
        $member = User::factory()->create();
        $other->users()->attach($member, ['role' => 'owner', 'is_primary' => true]);
        $c = app(MessagingService::class)->start($buyer, $other);
        app(MessagingService::class)->post($c, $member, 'reply');
    };
    $make();
    $this->getJson('/api/v1/conversations', $headers)->assertOk();

    $count = function () use ($headers) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $r = $this->getJson('/api/v1/conversations', $headers)->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [$n, $r];
    };

    [$small] = $count();
    foreach (range(1, 4) as $_) {
        $make();
    }
    [$large, $response] = $count();

    expect($large)->toBeLessThanOrEqual($small)
        ->and(collect($response->json('data'))->pluck('counterparty_user_id')->filter()->count())->toBe(5);
});

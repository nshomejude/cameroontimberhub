<?php

use App\Enums\DisputeCategory;
use App\Enums\DisputeStatus;
use App\Enums\TradeAssuranceMilestoneStatus;
use App\Models\Dispute;
use App\Models\Order;
use App\Models\TradeAssuranceAgreement;
use App\Models\TradeAssuranceMilestone;
use App\Models\User;
use App\Notifications\DisputeReplyNotification;
use App\Services\DisputeService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/SellerParityHelpers.php';

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Mail::fake();
});

function parityMilestone(Order $order, TradeAssuranceMilestoneStatus $status = TradeAssuranceMilestoneStatus::Pending, int $sequence = 1): TradeAssuranceMilestone
{
    $agreement = TradeAssuranceAgreement::query()->firstOrCreate(['order_id' => $order->getKey()]);

    return TradeAssuranceMilestone::create([
        'trade_assurance_agreement_id' => $agreement->getKey(),
        'title' => 'Milestone '.$sequence,
        'sequence' => $sequence,
        'status' => $status->value,
    ]);
}

/* ------------------------------------------------------ BC6 milestones */

it('requires a token for milestones', function () {
    ['order' => $order] = sellerParityOrder();

    $this->getJson("/api/v1/supplier/orders/{$order->reference_code}/milestones")->assertUnauthorized();
    $this->postJson("/api/v1/supplier/orders/{$order->reference_code}/milestones/1/start")->assertUnauthorized();
});

it('refuses a buyer account with no company (wrong side) with 403', function () {
    ['order' => $order, 'buyer' => $buyer] = sellerParityOrder();
    $m = parityMilestone($order);

    $this->getJson("/api/v1/supplier/orders/{$order->reference_code}/milestones", sellerAs($buyer))->assertForbidden();
    $this->postJson("/api/v1/supplier/orders/{$order->reference_code}/milestones/{$m->id}/start", [], sellerAs($buyer))->assertForbidden();
});

it('lists the seller order milestones in sequence with start actions', function () {
    ['order' => $order, 'seller' => $seller] = sellerParityOrder();
    parityMilestone($order, TradeAssuranceMilestoneStatus::InProgress, 2);
    $first = parityMilestone($order, TradeAssuranceMilestoneStatus::Pending, 1);

    $res = $this->getJson("/api/v1/supplier/orders/{$order->reference_code}/milestones", sellerAs($seller))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $first->id)
        ->assertJsonPath('data.0.can_start', true)
        ->assertJsonPath('data.0.actions.0.key', 'start')
        ->assertJsonPath('data.0.actions.0.method', 'POST')
        ->assertJsonPath('data.1.can_start', false)
        ->assertJsonPath('data.1.actions', []);

    expect($res->json('data.0.actions.0.path'))->toBe("supplier/orders/{$order->reference_code}/milestones/{$first->id}/start");
});

it('returns an empty list when the order has no agreement', function () {
    ['order' => $order, 'seller' => $seller] = sellerParityOrder();

    $this->getJson("/api/v1/supplier/orders/{$order->reference_code}/milestones", sellerAs($seller))
        ->assertOk()->assertJsonPath('data', []);
});

it('404s milestones of another company order', function () {
    ['order' => $order] = sellerParityOrder();
    $m = parityMilestone($order);
    [$outsider] = sellerParityOutsider();

    $this->getJson("/api/v1/supplier/orders/{$order->reference_code}/milestones", sellerAs($outsider))->assertNotFound();
    $this->postJson("/api/v1/supplier/orders/{$order->reference_code}/milestones/{$m->id}/start", [], sellerAs($outsider))->assertNotFound();
    expect($m->refresh()->status)->toBe(TradeAssuranceMilestoneStatus::Pending);
});

it('404s a milestone that belongs to a different order of the same seller', function () {
    ['order' => $order, 'seller' => $seller] = sellerParityOrder();
    ['order' => $otherOrder] = sellerParityOrder();
    $foreign = parityMilestone($otherOrder);

    $this->postJson("/api/v1/supplier/orders/{$order->reference_code}/milestones/{$foreign->id}/start", [], sellerAs($seller))->assertNotFound();
});

it('starts a pending milestone and logs the activity', function () {
    ['order' => $order, 'seller' => $seller] = sellerParityOrder();
    $m = parityMilestone($order);

    $this->postJson("/api/v1/supplier/orders/{$order->reference_code}/milestones/{$m->id}/start", [], sellerAs($seller))
        ->assertOk()
        ->assertJsonPath('data.status', 'in_progress')
        ->assertJsonPath('data.can_start', false);

    expect($m->refresh()->status)->toBe(TradeAssuranceMilestoneStatus::InProgress);

    $log = Activity::query()->where('event', 'milestone_started')->latest('id')->first();
    expect($log)->not->toBeNull()
        ->and($log->causer_id)->toBe($seller->id)
        ->and($log->subject_id)->toBe($m->id);
});

it('422s starting a milestone that is not pending', function (TradeAssuranceMilestoneStatus $status) {
    ['order' => $order, 'seller' => $seller] = sellerParityOrder();
    $m = parityMilestone($order, $status);

    $this->postJson("/api/v1/supplier/orders/{$order->reference_code}/milestones/{$m->id}/start", [], sellerAs($seller))
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'milestone_invalid_transition');

    expect($m->refresh()->status)->toBe($status);
})->with([
    TradeAssuranceMilestoneStatus::InProgress,
    TradeAssuranceMilestoneStatus::BuyerConfirmed,
    TradeAssuranceMilestoneStatus::Disputed,
    TradeAssuranceMilestoneStatus::Released,
]);

/* ------------------------------------------------------- BC7 disputes */

function parityDispute(array $parity, DisputeStatus $status = DisputeStatus::Opened): Dispute
{
    $dispute = app(DisputeService::class)->open($parity['order'], $parity['buyer'], DisputeCategory::Quality, 'Grade mismatch.');
    $dispute->update(['status' => $status->value]);

    return $dispute->refresh();
}

it('requires a token for the seller dispute endpoints', function () {
    $this->getJson('/api/v1/supplier/orders/X/disputes')->assertUnauthorized();
    $this->getJson('/api/v1/supplier/orders/X/disputes/1')->assertUnauthorized();
    $this->postJson('/api/v1/supplier/orders/X/disputes/1/messages')->assertUnauthorized();
    $this->postJson('/api/v1/supplier/orders/X/disputes/1/evidence')->assertUnauthorized();
});

it('refuses a buyer with no company (wrong side) with 403', function () {
    $p = sellerParityOrder();
    $d = parityDispute($p);

    $this->getJson("/api/v1/supplier/orders/{$p['order']->reference_code}/disputes", sellerAs($p['buyer']))->assertForbidden();
    $this->postJson("/api/v1/supplier/orders/{$p['order']->reference_code}/disputes/{$d->id}/messages", ['body' => 'x'], sellerAs($p['buyer']))->assertForbidden();
});

it('lists and shows disputes on the seller order', function () {
    $p = sellerParityOrder();
    $d = parityDispute($p);
    $ref = $p['order']->reference_code;

    $this->getJson("/api/v1/supplier/orders/{$ref}/disputes", sellerAs($p['seller']))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $d->id)
        ->assertJsonPath('data.0.order_reference', $ref)
        ->assertJsonPath('data.0.status', 'opened');

    $this->getJson("/api/v1/supplier/orders/{$ref}/disputes/{$d->id}", sellerAs($p['seller']))
        ->assertOk()
        ->assertJsonPath('data.id', $d->id)
        ->assertJsonPath('data.description', 'Grade mismatch.')
        ->assertJsonStructure(['data' => ['evidence', 'messages', 'can_reply']]);
});

it('keeps the dispute list query count bounded', function () {
    $p = sellerParityOrder();
    $ref = $p['order']->reference_code;
    $count = function () use ($p, $ref) {
        $headers = sellerAs($p['seller']);
        DB::flushQueryLog();
        DB::enableQueryLog();
        test()->getJson("/api/v1/supplier/orders/{$ref}/disputes", $headers)->assertOk();

        return count(DB::getQueryLog());
    };

    parityDispute($p);
    $small = $count();
    parityDispute($p);
    parityDispute($p);
    parityDispute($p);

    expect($count())->toBe($small);
});

it('404s disputes of another company order and a dispute of another order', function () {
    $p = sellerParityOrder();
    $d = parityDispute($p);
    [$outsider] = sellerParityOutsider();
    $ref = $p['order']->reference_code;

    foreach ([
        ['GET', "/api/v1/supplier/orders/{$ref}/disputes", []],
        ['GET', "/api/v1/supplier/orders/{$ref}/disputes/{$d->id}", []],
        ['POST', "/api/v1/supplier/orders/{$ref}/disputes/{$d->id}/messages", ['body' => 'hi']],
        ['POST', "/api/v1/supplier/orders/{$ref}/disputes/{$d->id}/evidence", []],
    ] as [$verb, $url, $payload]) {
        $this->json($verb, $url, $payload, sellerAs($outsider))->assertNotFound();
    }

    // A dispute id that belongs to a different order of the SAME seller company.
    $q = sellerParityOrder();
    $other = parityDispute($q);
    $this->getJson("/api/v1/supplier/orders/{$ref}/disputes/{$other->id}", sellerAs($p['seller']))->assertNotFound();
});

it('posts a seller message, advances the dispute and notifies the buyer', function () {
    Notification::fake();
    $p = sellerParityOrder();
    $d = parityDispute($p, DisputeStatus::CounterpartyResponsePending);

    $this->postJson("/api/v1/supplier/orders/{$p['order']->reference_code}/disputes/{$d->id}/messages", ['body' => 'We dispute that.'], sellerAs($p['seller']))
        ->assertCreated()
        ->assertJsonPath('data.status', 'under_review')
        ->assertJsonPath('data.messages.0.body', 'We dispute that.');

    expect($d->messages()->count())->toBe(1);
    Notification::assertSentTo($p['buyer'], DisputeReplyNotification::class);
    Notification::assertNotSentTo($p['seller'], DisputeReplyNotification::class);
});

it('validates the message body', function () {
    $p = sellerParityOrder();
    $d = parityDispute($p, DisputeStatus::CounterpartyResponsePending);
    $url = "/api/v1/supplier/orders/{$p['order']->reference_code}/disputes/{$d->id}/messages";

    $this->postJson($url, [], sellerAs($p['seller']))
        ->assertStatus(422)->assertJsonStructure(['error' => ['code', 'details' => ['body']]]);
    $this->postJson($url, ['body' => str_repeat('a', 4001)], sellerAs($p['seller']))->assertStatus(422);
});

it('422s a message or evidence on a closed dispute and writes nothing', function () {
    Storage::fake('documents');
    $p = sellerParityOrder();
    $d = parityDispute($p, DisputeStatus::Closed);
    $base = "/api/v1/supplier/orders/{$p['order']->reference_code}/disputes/{$d->id}";

    $this->postJson("{$base}/messages", ['body' => 'late'], sellerAs($p['seller']))
        ->assertStatus(422)->assertJsonPath('error.code', 'dispute_not_actionable');

    $this->post("{$base}/evidence", ['files' => [UploadedFile::fake()->create('a.pdf', 100, 'application/pdf')]], sellerAs($p['seller']))
        ->assertStatus(422)->assertJsonPath('error.code', 'dispute_not_actionable');

    expect($d->messages()->count())->toBe(0)->and($d->evidence()->count())->toBe(0);
    expect(Storage::disk('documents')->allFiles())->toBe([]);
});

it('stores several evidence files privately with one lifecycle transition', function () {
    Storage::fake('documents');
    Notification::fake();
    $p = sellerParityOrder();
    $d = parityDispute($p);

    $res = $this->post("/api/v1/supplier/orders/{$p['order']->reference_code}/disputes/{$d->id}/evidence", [
        'description' => 'Delivery note and photos',
        'files' => [
            UploadedFile::fake()->create('note.pdf', 200, 'application/pdf'),
            UploadedFile::fake()->image('photo.jpg', 200, 200),
        ],
    ], sellerAs($p['seller']))
        ->assertCreated()
        ->assertJsonPath('data.status', 'counterparty_response_pending')
        ->assertJsonCount(2, 'data.evidence')
        ->assertJsonPath('data.evidence.0.has_file', true);

    expect($res->getContent())->not->toContain('storage_path')->not->toContain('disputes/');
    expect($d->evidence()->count())->toBe(2)->and(Storage::disk('documents')->allFiles())->toHaveCount(2);
    Notification::assertSentTo($p['buyer'], DisputeReplyNotification::class);
});

it('validates evidence files: required, count, type and size', function () {
    Storage::fake('documents');
    $p = sellerParityOrder();
    $d = parityDispute($p);
    $url = "/api/v1/supplier/orders/{$p['order']->reference_code}/disputes/{$d->id}/evidence";
    $h = fn () => sellerAs($p['seller']);

    $this->postJson($url, [], $h())->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['files']]]);

    $this->post($url, ['files' => [UploadedFile::fake()->create('x.exe', 10, 'application/x-msdownload')]], $h())
        ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['files.0']]]);

    $this->post($url, ['files' => [UploadedFile::fake()->create('big.pdf', 15 * 1024 + 1, 'application/pdf')]], $h())
        ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['files.0']]]);

    $six = array_map(fn ($i) => UploadedFile::fake()->create("f{$i}.pdf", 10, 'application/pdf'), range(1, 6));
    $this->post($url, ['files' => $six], $h())->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['files']]]);

    expect($d->evidence()->count())->toBe(0)->and($d->refresh()->status)->toBe(DisputeStatus::Opened);
});

it('refuses evidence a second time once the dispute moved on (422)', function () {
    Storage::fake('documents');
    $p = sellerParityOrder();
    $d = parityDispute($p);
    $url = "/api/v1/supplier/orders/{$p['order']->reference_code}/disputes/{$d->id}/evidence";
    $file = fn () => ['files' => [UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')]];

    $this->post($url, $file(), sellerAs($p['seller']))->assertCreated();
    $this->post($url, $file(), sellerAs($p['seller']))->assertStatus(422)->assertJsonPath('error.code', 'dispute_not_actionable');

    expect($d->evidence()->count())->toBe(1);
});

it('returns the milestone list with exactly the mobile contract keys (plus additive actions)', function () {
    ['order' => $order, 'seller' => $seller] = sellerParityOrder();
    $m = parityMilestone($order);
    $m->forceFill(['amount_share_percent' => 25, 'expected_completion_date' => '2030-01-15'])->save();

    $res = $this->getJson("/api/v1/supplier/orders/{$order->reference_code}/milestones", sellerAs($seller))->assertOk();
    $row = $res->json('data.0');

    expect(array_keys($row))->toEqualCanonicalizing(['id', 'title', 'status', 'status_label', 'amount', 'currency', 'due_at', 'confirmed_at', 'can_start', 'actions'])
        ->and($row['amount'])->toBe(number_format((float) $order->total_amount * 0.25, 2, '.', ''))
        ->and($row['currency'])->toBe($order->currency->value)
        ->and($row['due_at'])->toBe('2030-01-15')
        ->and($row['confirmed_at'])->toBeNull();
});

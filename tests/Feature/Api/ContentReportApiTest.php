<?php

use App\Enums\ProductStatus;
use App\Enums\ReportStatus;
use App\Models\Company;
use App\Models\ContentReport;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Product;
use App\Models\User;
use App\Notifications\ContentReportedStaffNotification;
use App\Services\ContentReportService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
});

function bearer(User $user): array
{
    return ['Authorization' => 'Bearer '.$user->createToken('t')->plainTextToken];
}

function postReport(User $user, array $body)
{
    // The sanctum guard caches the first resolved user for the whole test
    // process; forget it so each call authenticates from its own token.
    app('auth')->forgetGuards();

    return test()->postJson('/api/v1/reports', $body, bearer($user));
}

/** buyer <-> visible company (owner user + a second member) thread with a message from each side. */
function reportThread(): array
{
    $buyer = User::factory()->create(['name' => 'Bea Buyer']);
    $company = Company::factory()->publiclyVisible()->create();
    $owner = User::factory()->create();
    $company->users()->attach($owner, ['role' => 'owner', 'is_primary' => true]);
    $conversation = Conversation::factory()->create(['user_id' => $buyer->id, 'company_id' => $company->id, 'subject' => 'Iroko']);
    $buyerMsg = Message::factory()->create(['conversation_id' => $conversation->id, 'sender_user_id' => $buyer->id, 'body' => 'hello from buyer']);
    $supplierMsg = Message::factory()->create(['conversation_id' => $conversation->id, 'sender_user_id' => $owner->id, 'sender_company_id' => $company->id, 'body' => 'send me money <b>now</b>']);

    return compact('buyer', 'company', 'owner', 'conversation', 'buyerMsg', 'supplierMsg');
}

it('reports a message with a snapshot and resolves the author', function () {
    $t = reportThread();

    $res = postReport($t['buyer'], ['type' => 'message', 'id' => $t['supplierMsg']->id, 'reason' => 'fraud', 'note' => 'scam <script>x</script>'])
        ->assertCreated()->assertJsonPath('data.status', 'open');

    $r = ContentReport::findOrFail($res->json('data.id'));
    expect($r->reported_user_id)->toBe($t['owner']->id)
        ->and($r->note)->toBe('scam x')
        ->and($r->snapshot['body'])->toBe('send me money <b>now</b>')
        ->and($r->snapshot['conversation_id'])->toBe($t['conversation']->id)
        ->and($r->snapshot['sender_user_id'])->toBe($t['owner']->id)
        ->and($r->snapshot)->toHaveKeys(['type', 'created_at']);
});

it('snapshot survives deletion of the message', function () {
    $t = reportThread();
    postReport($t['buyer'], ['type' => 'message', 'id' => $t['supplierMsg']->id, 'reason' => 'spam'])->assertCreated();
    $t['supplierMsg']->forceDelete();
    expect(ContentReport::first()->snapshot['body'])->toBe('send me money <b>now</b>');
});

it('reports a conversation with participants and last 5 messages', function () {
    $t = reportThread();
    foreach (range(1, 6) as $i) {
        Message::factory()->create(['conversation_id' => $t['conversation']->id, 'sender_user_id' => $t['buyer']->id, 'body' => "m$i"]);
    }

    $res = postReport($t['owner'], ['type' => 'conversation', 'id' => $t['conversation']->id, 'reason' => 'harassment'])->assertCreated();
    $r = ContentReport::findOrFail($res->json('data.id'));

    expect($r->reported_user_id)->toBe($t['buyer']->id)
        ->and($r->snapshot['last_messages'])->toHaveCount(5)->and($r->snapshot['last_messages'][4])->toBe('m6')
        ->and($r->snapshot['buyer']['name'])->toBe('Bea Buyer');

    // the buyer reporting sees the company owner as the other party
    $res = postReport($t['buyer'], ['type' => 'conversation', 'id' => $t['conversation']->id, 'reason' => 'spam'])->assertCreated();
    expect(ContentReport::find($res->json('data.id'))->reported_user_id)->toBe($t['owner']->id);
});

it('reports a public product and a public company', function () {
    $t = reportThread();
    $product = Product::factory()->create(['company_id' => $t['company']->id, 'status' => ProductStatus::Active, 'name' => 'Iroko Planks']);
    $reporter = User::factory()->create();

    $p = ContentReport::find(postReport($reporter, ['type' => 'product', 'id' => $product->id, 'reason' => 'illegal'])->assertCreated()->json('data.id'));
    expect($p->reported_user_id)->toBe($t['owner']->id)
        ->and($p->snapshot['name'])->toBe('Iroko Planks')
        ->and($p->snapshot['company_name'])->toBe($t['company']->name);

    $c = ContentReport::find(postReport($reporter, ['type' => 'company', 'id' => $t['company']->id, 'reason' => 'fraud'])->assertCreated()->json('data.id'));
    expect($c->reported_user_id)->toBe($t['owner']->id)->and($c->snapshot['name'])->toBe($t['company']->name)
        ->and($c->snapshot['slug'])->toBe($t['company']->slug);
});

it('reports a user and masks the email in the snapshot', function () {
    $t = reportThread();
    $t['owner']->forceFill(['email' => 'secret.person@example.com'])->save();

    $r = ContentReport::find(postReport(User::factory()->create(), ['type' => 'user', 'id' => $t['owner']->id, 'reason' => 'other'])->assertCreated()->json('data.id'));
    expect($r->reported_user_id)->toBe($t['owner']->id)
        ->and($r->snapshot['email'])->toBe('s***@example.com')
        ->and(json_encode($r->snapshot))->not->toContain('secret.person');
});

it('allows reporting a conversation counterpart user and refuses strangers', function () {
    $t = reportThread();
    // supplier-side owner can report the buyer: they share a conversation
    postReport($t['owner'], ['type' => 'user', 'id' => $t['buyer']->id, 'reason' => 'spam'])->assertCreated();
    // an unrelated user cannot see the buyer
    postReport(User::factory()->create(), ['type' => 'user', 'id' => $t['buyer']->id, 'reason' => 'spam'])
        ->assertNotFound()->assertJsonPath('error.code', 'report_target_not_found');
});

it('refuses targets the reporter cannot see', function () {
    $t = reportThread();
    $stranger = User::factory()->create();

    foreach ([['message', $t['buyerMsg']->id], ['conversation', $t['conversation']->id]] as [$type, $id]) {
        postReport($stranger, ['type' => $type, 'id' => $id, 'reason' => 'spam'])
            ->assertNotFound()->assertJsonPath('error.code', 'report_target_not_found');
    }

    $hidden = Company::factory()->create(); // not publicly visible
    $draft = Product::factory()->create(['company_id' => $t['company']->id, 'status' => ProductStatus::Draft]);
    $hiddenProduct = Product::factory()->create(['company_id' => $hidden->id, 'status' => ProductStatus::Active]);

    postReport($stranger, ['type' => 'company', 'id' => $hidden->id, 'reason' => 'spam'])->assertNotFound();
    postReport($stranger, ['type' => 'product', 'id' => $draft->id, 'reason' => 'spam'])->assertNotFound();
    postReport($stranger, ['type' => 'product', 'id' => $hiddenProduct->id, 'reason' => 'spam'])->assertNotFound();
    postReport($stranger, ['type' => 'message', 'id' => 999999, 'reason' => 'spam'])->assertNotFound();
    expect(ContentReport::count())->toBe(0);

    $svc = app(ContentReportService::class);
    expect($svc->canReport($stranger, \App\Enums\ReportableKind::Company, $t['company']->id))->toBeTrue()
        ->and($svc->canReport($stranger, \App\Enums\ReportableKind::Company, $hidden->id))->toBeFalse()
        ->and($svc->canReport($t['owner'], \App\Enums\ReportableKind::Company, $t['company']->id))->toBeFalse();
});

it('refuses reporting yourself or your own content', function () {
    $t = reportThread();
    $product = Product::factory()->create(['company_id' => $t['company']->id, 'status' => ProductStatus::Active]);

    foreach ([
        [$t['buyer'], 'message', $t['buyerMsg']->id],
        [$t['buyer'], 'user', $t['buyer']->id],
        [$t['owner'], 'company', $t['company']->id],
        [$t['owner'], 'product', $product->id],
    ] as [$user, $type, $id]) {
        postReport($user, ['type' => $type, 'id' => $id, 'reason' => 'spam'])
            ->assertStatus(422)->assertJsonPath('error.code', 'cannot_report_self');
    }
});

it('is idempotent while open and allows a new report after dismissal', function () {
    $t = reportThread();
    $body = ['type' => 'message', 'id' => $t['supplierMsg']->id, 'reason' => 'spam'];

    $first = postReport($t['buyer'], $body)->assertCreated();
    $second = postReport($t['buyer'], $body)->assertOk();

    expect($second->json('data.id'))->toBe($first->json('data.id'))->and(ContentReport::count())->toBe(1);
    Notification::assertSentTimes(ContentReportedStaffNotification::class, 0); // no staff yet

    ContentReport::first()->update(['status' => ReportStatus::Dismissed]);
    $third = postReport($t['buyer'], $body)->assertCreated();
    expect($third->json('data.id'))->not->toBe($first->json('data.id'))->and(ContentReport::count())->toBe(2);
});

it('validates type, reason, id and note', function () {
    $user = User::factory()->create();

    postReport($user, ['type' => 'banana', 'id' => 1, 'reason' => 'nope'])
        ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonStructure(['error' => ['details' => ['type', 'reason']]]);
    postReport($user, [])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['type', 'id', 'reason']]]);
    postReport($user, ['type' => 'message', 'id' => 1, 'reason' => 'spam', 'note' => str_repeat('a', 1001)])
        ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed')->assertJsonStructure(['error' => ['details' => ['note']]]);

    $t = reportThread();
    postReport($t['buyer'], ['type' => 'message', 'id' => $t['supplierMsg']->id, 'reason' => 'spam', 'note' => str_repeat('a', 1000)])->assertCreated();
});

it('requires authentication', function () {
    $this->postJson('/api/v1/reports', [])->assertUnauthorized();
    $this->getJson('/api/v1/reports/reasons')->assertUnauthorized();
});

it('lists reasons in english and french', function () {
    $user = User::factory()->create();

    $en = $this->getJson('/api/v1/reports/reasons', bearer($user))->assertOk();
    expect(collect($en->json('data'))->pluck('key')->all())->toBe(['spam', 'harassment', 'fraud', 'illegal', 'inappropriate', 'other'])
        ->and($en->json('data.0.label'))->toBe('Spam or unwanted promotion');

    $fr = $this->getJson('/api/v1/reports/reasons', bearer($user) + ['Accept-Language' => 'fr'])->assertOk();
    expect($fr->json('data.0.label'))->toBe('Spam ou promotion non sollicitée');
});

it('throttles at 10 per hour and 30 per day with the error envelope', function () {
    $t = reportThread();
    foreach (range(1, 10) as $i) {
        postReport($t['buyer'], ['type' => 'x', 'id' => 1, 'reason' => 'spam'])->assertStatus(422);
    }
    postReport($t['buyer'], ['type' => 'x', 'id' => 1, 'reason' => 'spam'])
        ->assertStatus(429)->assertJsonStructure(['error' => ['code', 'message']]);

    // another user is unaffected by that user's hourly cap
    postReport(User::factory()->create(), ['type' => 'x', 'id' => 1, 'reason' => 'spam'])->assertStatus(422);

    // the daily cap is its own limiter: 3 hourly windows of 10 fill it
    $user = User::factory()->create();
    foreach (range(1, 3) as $hour) {
        foreach (range(1, 10) as $i) {
            postReport($user, ['type' => 'x', 'id' => 1, 'reason' => 'spam'])->assertStatus(422);
        }
        $this->travel(61)->minutes();
    }
    postReport($user, ['type' => 'x', 'id' => 1, 'reason' => 'spam'])->assertStatus(429);
});

it('notifies only staff with inquiries.review, capped at 20, and not the reporter', function () {
    $t = reportThread();
    $reviewer = User::factory()->create();
    $reviewer->givePermissionTo('inquiries.review');
    $plain = User::factory()->create();
    $selfReviewer = $t['buyer'];
    $selfReviewer->givePermissionTo('inquiries.review');

    postReport($t['buyer'], ['type' => 'message', 'id' => $t['supplierMsg']->id, 'reason' => 'fraud', 'note' => 'nope'])->assertCreated();

    Notification::assertSentTo($reviewer, ContentReportedStaffNotification::class);
    Notification::assertNotSentTo($plain, ContentReportedStaffNotification::class);
    Notification::assertNotSentTo($t['buyer'], ContentReportedStaffNotification::class);
    Notification::assertNotSentTo($t['owner'], ContentReportedStaffNotification::class);
});

it('caps staff recipients at 20', function () {
    $t = reportThread();
    User::factory()->count(25)->create()->each->givePermissionTo('inquiries.review');

    postReport($t['buyer'], ['type' => 'message', 'id' => $t['supplierMsg']->id, 'reason' => 'spam'])->assertCreated();
    Notification::assertSentTimes(ContentReportedStaffNotification::class, 20);
});

it('renders the staff notification and queues it', function () {
    $t = reportThread();
    $report = ContentReport::create([
        'reporter_id' => $t['buyer']->id, 'reportable_type' => 'message', 'reportable_id' => $t['supplierMsg']->id,
        'reason' => 'fraud', 'note' => '<b>hi</b>', 'status' => 'open',
    ]);
    $n = new ContentReportedStaffNotification($report);
    $staff = User::factory()->create();

    expect($n)->toBeInstanceOf(\Illuminate\Contracts\Queue\ShouldQueue::class)
        ->and(method_exists($n, 'failed'))->toBeTrue()
        ->and($n->via($staff))->toBe(['mail', 'database'])
        ->and($n->toArray($staff))->toMatchArray(['type' => 'content_reported_staff', 'report_id' => $report->id, 'reason' => 'fraud']);

    $html = (string) app(\Illuminate\Mail\Markdown::class)->render($n->toMail($staff)->markdown, $n->toMail($staff)->data());
    expect($html)->toContain('Fraud or a scam')->and($html)->not->toContain('<b>hi</b>');
});

it('still records the report when notifying staff throws', function () {
    $t = reportThread();
    User::factory()->create()->givePermissionTo('inquiries.review');
    Notification::shouldReceive('send')->andThrow(new RuntimeException('mail down'));

    postReport($t['buyer'], ['type' => 'message', 'id' => $t['supplierMsg']->id, 'reason' => 'spam'])->assertCreated();
    expect(ContentReport::count())->toBe(1);
});

it('still records the report when the staff permission does not exist', function () {
    $t = reportThread();
    Permission::where('name', 'inquiries.review')->delete();
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    postReport($t['buyer'], ['type' => 'message', 'id' => $t['supplierMsg']->id, 'reason' => 'spam'])->assertCreated();
});

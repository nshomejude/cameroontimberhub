<?php

use App\Enums\ProductStatus;
use App\Models\CompanySuspensionRequest;
use App\Models\ContentReport;
use App\Models\User;
use App\Notifications\ModerationWarningNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Api/StaffAdmin/StaffAdminHelpers.php';
require_once __DIR__.'/ContentReportQueueHelpers.php';

beforeEach(function () {
    staffAdminSeed();
    $this->staff = staffAdminUser('moderator');
    $this->h = staffAdminBearer($this->staff);
});

const CQ = '/api/v1/staff/moderation/reports';

it('lists reports with filters, newest first', function () {
    [$fraud] = cqMessageReport();
    $spam = cqReport('user', $this->staff->id);
    $done = cqReport('user', $this->staff->id, ['status' => 'dismissed', 'reason' => 'harassment']);

    $this->getJson(CQ, $this->h)->assertOk()->assertJsonCount(3, 'data')->assertJsonPath('data.0.id', $done->id)
        ->assertJsonStructure(['data' => [['id', 'kind', 'reason', 'status', 'reporter', 'reported_user', 'created_at']], 'meta' => ['total'], 'links']);
    $this->getJson(CQ.'?status=open', $this->h)->assertJsonCount(2, 'data');
    $this->getJson(CQ.'?reason=fraud', $this->h)->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $fraud->id);
    $this->getJson(CQ.'?kind=user&status=open', $this->h)->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $spam->id);
    $this->getJson(CQ.'?status=bogus', $this->h)->assertStatus(422);
});

it('has a bounded query count regardless of rows', function () {
    cqReport('user', $this->staff->id, ['reported_user_id' => $this->staff->id]);
    $this->getJson(CQ, $this->h)->assertOk();

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->getJson(CQ, $this->h)->assertOk();
    $base = count(DB::getQueryLog());

    foreach (range(1, 8) as $i) {
        cqMessageReport();
    }
    DB::flushQueryLog();
    $this->getJson(CQ, $this->h)->assertOk()->assertJsonCount(9, 'data');

    expect(count(DB::getQueryLog()))->toBe($base);
});

it('shows detail with live content', function () {
    [$report] = cqMessageReport('hello <b>there</b>');

    $this->getJson(CQ.'/'.$report->id, $this->h)->assertOk()
        ->assertJsonPath('data.content.source', 'live')
        ->assertJsonPath('data.content.fields.body', 'hello <b>there</b>')
        ->assertJsonPath('data.note', 'Looks wrong to me.')
        ->assertJsonPath('data.other_open_reports_about_user', 0);
    $this->getJson(CQ.'/9999', $this->h)->assertNotFound();
});

it('shows detail when the content is gone', function () {
    [$report, $message] = cqMessageReport();
    $message->delete();

    $this->getJson(CQ.'/'.$report->id, $this->h)->assertOk()
        ->assertJsonPath('data.content.source', 'unavailable');
});

it('shows the snapshot when the content is gone and a snapshot exists', function () {
    [$report, $message] = cqMessageReport();
    $report->setAttribute('snapshot', ['body' => 'Snap body']);
    $report->saveQuietly();
    $message->delete();

    $this->getJson(CQ.'/'.$report->id, $this->h)->assertOk()
        ->assertJsonPath('data.content.source', 'snapshot')->assertJsonPath('data.content.fields.body', 'Snap body');
})->skip(fn () => ! Illuminate\Support\Facades\Schema::hasColumn('content_reports', 'snapshot'), 'snapshot column ships with the report API unit');

it('dismisses', function () {
    [$report] = cqMessageReport();

    $this->postJson(CQ.'/'.$report->id.'/dismiss', ['note' => 'fine'], $this->h)->assertOk()
        ->assertJsonPath('data.status', 'dismissed')->assertJsonPath('data.resolution', 'dismissed');

    expect(Activity::query()->where('event', 'report_dismissed')->first()->causer_id)->toBe($this->staff->id);
});

it('refuses a second decision with 422 invalid_transition', function () {
    [$report] = cqMessageReport();
    $this->postJson(CQ.'/'.$report->id.'/dismiss', [], $this->h)->assertOk();

    $this->postJson(CQ.'/'.$report->id.'/dismiss', [], $this->h)->assertStatus(422)->assertJsonPath('error.code', 'invalid_transition');
    $this->postJson(CQ.'/'.$report->id.'/action', ['resolution' => 'other', 'note' => 'a long enough note'], $this->h)
        ->assertStatus(422)->assertJsonPath('error.code', 'invalid_transition');
});

it('unpublishes the listing via action', function () {
    [$report, $product] = cqProductReport();

    $this->postJson(CQ.'/'.$report->id.'/action', ['resolution' => 'unpublish_listing'], $this->h)->assertOk()
        ->assertJsonPath('data.resolution', 'listing_unpublished');

    expect($product->fresh()->status)->toBe(ProductStatus::Draft);
});

it('rejects unpublish for a non-listing report without resolving it', function () {
    $report = cqReport('user', $this->staff->id);

    $this->postJson(CQ.'/'.$report->id.'/action', ['resolution' => 'unpublish_listing'], $this->h)->assertStatus(422)
        ->assertJsonPath('error.code', 'invalid_transition');
    expect($report->fresh()->isOpen())->toBeTrue();
});

it('requests suspension via action', function () {
    [$report, $product, $company] = cqProductReport();

    $this->postJson(CQ.'/'.$report->id.'/action', ['resolution' => 'request_suspension', 'note' => 'repeat offender here'], $this->h)->assertOk()
        ->assertJsonPath('data.resolution', 'suspension_requested');

    expect(CompanySuspensionRequest::query()->where('company_id', $company->id)->where('status', 'pending')->count())->toBe(1);
});

it('warns the user via action and requires a 10+ char note', function () {
    Notification::fake();
    [$report] = cqMessageReport();

    $this->postJson(CQ.'/'.$report->id.'/action', ['resolution' => 'warn_user'], $this->h)->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
    $this->postJson(CQ.'/'.$report->id.'/action', ['resolution' => 'warn_user', 'note' => 'short'], $this->h)->assertStatus(422);
    $this->postJson(CQ.'/'.$report->id.'/action', ['resolution' => 'warn_user', 'note' => 'Please stop doing that.'], $this->h)->assertOk()
        ->assertJsonPath('data.resolution', 'user_warned');

    Notification::assertSentTo(User::find($report->reported_user_id), ModerationWarningNotification::class);
});

it('requires a note for other and validates the resolution', function () {
    [$report] = cqMessageReport();

    $this->postJson(CQ.'/'.$report->id.'/action', ['resolution' => 'other'], $this->h)->assertStatus(422);
    $this->postJson(CQ.'/'.$report->id.'/action', ['resolution' => 'nuke'], $this->h)->assertStatus(422);
    $this->postJson(CQ.'/'.$report->id.'/action', [], $this->h)->assertStatus(422);
    $this->postJson(CQ.'/'.$report->id.'/action', ['resolution' => 'other', 'note' => 'Handled offline today.'], $this->h)->assertOk()
        ->assertJsonPath('data.status', 'actioned');
});

it('checks the permission before validating', function () {
    [$report] = cqMessageReport();
    $h = staffAdminBearer(staffAdminUser('support_officer'));

    $this->postJson(CQ.'/'.$report->id.'/action', [], $h)->assertForbidden()->assertJsonPath('error.code', 'permission_denied');
    $this->getJson(CQ, $h)->assertForbidden();
});

it('is closed to non-staff and unauthenticated callers', function () {
    $buyer = User::factory()->create();
    $buyer->assignRole('buyer');

    $this->getJson(CQ)->assertUnauthorized();
    $this->getJson(CQ, staffAdminBearer($buyer))->assertForbidden()->assertJsonPath('error.code', 'staff_only');
});

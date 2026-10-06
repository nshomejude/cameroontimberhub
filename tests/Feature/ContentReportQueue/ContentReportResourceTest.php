<?php

use App\Enums\CompanyStatus;
use App\Enums\ProductStatus;
use App\Filament\Resources\ContentReports\ContentReportResource;
use App\Filament\Resources\ContentReports\Pages\ListContentReports;
use App\Filament\Resources\ContentReports\Pages\ViewContentReport;
use App\Models\Company;
use App\Models\CompanySuspensionRequest;
use App\Models\ContentReport;
use App\Models\User;
use App\Notifications\ModerationWarningNotification;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/ContentReportQueueHelpers.php';

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->staff = User::factory()->create();
    $this->staff->assignRole('moderator');
    $this->actingAs($this->staff);
});

function cqView(ContentReport $r)
{
    return Livewire::test(ViewContentReport::class, ['record' => $r->getKey()]);
}

it('lists open reports by default and filters by status, reason and kind', function () {
    [$open] = cqMessageReport();
    $dismissed = cqReport('user', $this->staff->id, ['status' => 'dismissed', 'reason' => 'harassment']);
    $spamUser = cqReport('user', $this->staff->id, ['reason' => 'spam']);

    Livewire::test(ListContentReports::class)
        ->assertCanSeeTableRecords([$open, $spamUser])
        ->assertCanNotSeeTableRecords([$dismissed])
        ->filterTable('status', 'dismissed')
        ->assertCanSeeTableRecords([$dismissed])->assertCanNotSeeTableRecords([$open])
        ->filterTable('status', 'open')
        ->filterTable('reason', 'fraud')
        ->assertCanSeeTableRecords([$open])->assertCanNotSeeTableRecords([$spamUser])
        ->removeTableFilter('reason')
        ->filterTable('reportable_type', 'user')
        ->assertCanSeeTableRecords([$spamUser])->assertCanNotSeeTableRecords([$open]);
});

it('is gated on inquiries.review', function () {
    $this->actingAs(User::factory()->create()->assignRole('support_officer'));
    expect(ContentReportResource::canViewAny())->toBeFalse();
    $this->get(ContentReportResource::getUrl('index'))->assertForbidden();

    $this->actingAs($this->staff);
    expect(ContentReportResource::canViewAny())->toBeTrue()->and(ContentReportResource::canCreate())->toBeFalse();
});

it('shows the live reported message escaped, the reporter note and other open reports count', function () {
    [$report, $message] = cqMessageReport('<script>alert(1)</script> pay me');
    cqReport('user', $this->staff->id, ['reported_user_id' => $report->reported_user_id]);
    $report->update(['note' => '<b>reporter note</b>']);

    cqView($report)
        ->assertSuccessful()
        ->assertSee('Live record')
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt; pay me', false)
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertSee('&lt;b&gt;reporter note&lt;/b&gt;', false)
        ->assertSee('Other open reports about this user');

    expect(app(App\Services\ContentReportModerationService::class)->otherOpenReportsAboutUser($report))->toBe(1);
});

it('falls back to the snapshot when the reported record was deleted', function () {
    [$report, $message] = cqMessageReport();
    $report->forceFill(['snapshot' => ['body' => 'Original <i>text</i>', 'sender' => 'Mallory']])->saveQuietly();
    $message->delete();

    cqView($report->fresh())
        ->assertSuccessful()
        ->assertSee('Snapshot taken when reported')
        ->assertSee('Original &lt;i&gt;text&lt;/i&gt;', false)
        ->assertSee('Mallory');
})->skip(fn () => ! Illuminate\Support\Facades\Schema::hasColumn('content_reports', 'snapshot'), 'snapshot column ships with the report API unit');

it('says the content is unavailable when deleted and no snapshot exists', function () {
    [$report, $message] = cqMessageReport();
    $message->delete();

    cqView($report)->assertSuccessful()->assertSee('Unavailable');
});

it('dismisses a report with activity log and reviewer fields', function () {
    [$report] = cqMessageReport();

    cqView($report)
        ->callAction('dismiss', ['note' => 'Not a violation'])
        ->assertNotified('Report dismissed');

    $r = $report->fresh();
    expect($r->status->value)->toBe('dismissed')->and($r->resolution)->toBe('dismissed')
        ->and($r->reviewed_by)->toBe($this->staff->id)->and($r->reviewed_at)->not->toBeNull()
        ->and($r->resolution_note)->toBe('Not a violation');

    $log = Activity::query()->where('event', 'report_dismissed')->latest('id')->first();
    expect($log)->not->toBeNull()->and($log->causer_id)->toBe($this->staff->id)->and($log->subject_id)->toBe($report->id);
});

it('unpublishes the reported listing', function () {
    [$report, $product] = cqProductReport();

    cqView($report)->callAction('unpublishListing', ['note' => 'Fake grade'])->assertNotified('Listing unpublished');

    expect($product->fresh()->status)->toBe(ProductStatus::Draft)
        ->and($report->fresh()->resolution)->toBe('listing_unpublished')
        ->and($report->fresh()->status->value)->toBe('actioned')
        ->and(Activity::query()->where('event', 'report_listing_unpublished')->count())->toBe(1);
});

it('requests a company suspension through the two-person flow', function () {
    [$report, $product, $company] = cqProductReport();

    cqView($report)->callAction('requestSuspension', ['note' => 'Repeated fraud'])->assertNotified();

    $req = CompanySuspensionRequest::query()->where('company_id', $company->id)->first();
    expect($req)->not->toBeNull()->and($req->status)->toBe('pending')->and($req->requested_by)->toBe($this->staff->id)
        ->and($company->fresh()->status)->toBe(CompanyStatus::Verified)
        ->and($report->fresh()->resolution)->toBe('suspension_requested')
        ->and(Activity::query()->where('event', 'report_suspension_requested')->count())->toBe(1);
});

it('maps a company-kind report to that company for suspension', function () {
    $company = Company::factory()->verified()->create();
    $report = cqReport('company', $company->id);

    cqView($report)->callAction('requestSuspension', ['note' => '']);

    expect(CompanySuspensionRequest::query()->where('company_id', $company->id)->exists())->toBeTrue();
});

it('does not resolve the report when suspension is impossible', function () {
    $company = Company::factory()->status(CompanyStatus::Pending)->create();
    $report = cqReport('company', $company->id);

    cqView($report)->callAction('requestSuspension', [])->assertNotified('Action not possible');

    expect($report->fresh()->isOpen())->toBeTrue()
        ->and(CompanySuspensionRequest::query()->count())->toBe(0);
});

it('queues a neutral warning to the reported user', function () {
    Notification::fake();
    [$report, $message] = cqMessageReport();

    cqView($report)->callAction('warnUser', ['note' => 'Please stop posting payment requests.'])->assertNotified('Warning sent');

    Notification::assertSentTo(User::find($report->reported_user_id), ModerationWarningNotification::class, fn ($n) => $n->staffNote === 'Please stop posting payment requests.');
    expect($report->fresh()->resolution)->toBe('user_warned')
        ->and(Activity::query()->where('event', 'report_user_warned')->count())->toBe(1);
});

it('queues the warning notification (ShouldQueue, mail + database)', function () {
    $n = new ModerationWarningNotification('x');
    expect($n)->toBeInstanceOf(Illuminate\Contracts\Queue\ShouldQueue::class)
        ->and($n->via(new User))->toBe(['mail', 'database'])
        ->and(method_exists($n, 'failed'))->toBeTrue();
    $n->failed(new RuntimeException('boom'));
});

it('requires a note to warn or mark actioned', function () {
    [$report] = cqMessageReport();

    cqView($report)->callAction('warnUser', ['note' => ''])->assertHasActionErrors(['note' => 'required']);
    cqView($report)->callAction('markActioned', ['note' => ''])->assertHasActionErrors(['note' => 'required']);
    expect($report->fresh()->isOpen())->toBeTrue();
});

it('marks a report actioned with a note', function () {
    [$report] = cqMessageReport();

    cqView($report)->callAction('markActioned', ['note' => 'Handled by phone call.'])->assertNotified('Report marked as actioned');

    expect($report->fresh()->resolution)->toBe('other')->and($report->fresh()->resolution_note)->toBe('Handled by phone call.');
});

it('refuses to act on a report that is no longer open, with a notification', function () {
    [$report] = cqMessageReport();
    $page = cqView($report);

    // Another staff member handles it while this page is open.
    app(App\Services\ContentReportModerationService::class)->dismiss($report, User::factory()->create(), 'first');

    $page->callAction('markActioned', ['note' => 'Second decision here.']);

    $r = $report->fresh();
    expect($r->resolution)->toBe('dismissed')->and(Activity::query()->where('event', 'report_other')->count())->toBe(0);
});

it('hides the actions once the report is handled and from users without the permission', function () {
    [$report] = cqMessageReport();
    $report->update(['status' => 'dismissed']);

    cqView($report)->assertActionHidden('dismiss')->assertActionHidden('warnUser');

    $this->actingAs(User::factory()->create()->assignRole('support_officer'));
    Livewire::test(ViewContentReport::class, ['record' => $report->getKey()])->assertForbidden();
});

it("renders an in-memory snapshot when the live record is gone (service level)", function () {
    [$report, $message] = cqMessageReport();
    $message->delete();
    $report->setAttribute("snapshot", json_encode(["body" => "Snap <b>x</b>"]));

    $content = app(App\Services\ContentReportModerationService::class)->content($report);

    expect($content["source"])->toBe("snapshot")->and($content["fields"]["body"])->toBe("Snap <b>x</b>");
});

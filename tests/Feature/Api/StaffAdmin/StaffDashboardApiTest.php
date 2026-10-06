<?php

use App\Enums\DisputeCategory;
use App\Enums\DisputeStatus;
use App\Enums\ReportStatus;
use App\Enums\SupportTicketCategory;
use App\Enums\SupportTicketStatus;
use App\Models\Company;
use App\Models\CompanyDocument;
use App\Models\ContentReport;
use App\Models\Dispute;
use App\Models\Order;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\Rfq;
use App\Models\RfqCompany;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\VerificationBadge;
use App\Models\VerificationRequest;
use App\Services\DisputeService;
use App\Services\QuoteService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

require_once __DIR__.'/StaffAdminHelpers.php';

beforeEach(function () {
    staffAdminSeed();
    Mail::fake();
});

function staffDashDispute(DisputeStatus $status = DisputeStatus::Opened): Dispute
{
    $supplierCompany = Company::factory()->publiclyVisible()->create();
    $buyer = User::factory()->create();
    $rfq = Rfq::factory()->approved()->create(['buyer_email' => $buyer->email, 'user_id' => $buyer->getKey()]);
    $rfq->items()->create(['species_text' => 'Sapele', 'form' => 'sawn', 'quantity' => 100, 'unit' => 'm3']);
    $routing = RfqCompany::create(['rfq_id' => $rfq->getKey(), 'company_id' => $supplierCompany->getKey(), 'status' => 'sent', 'routed_at' => now()]);
    $quote = Quote::factory()->submitted()->create(['rfq_id' => $rfq->getKey(), 'company_id' => $supplierCompany->getKey(), 'rfq_company_id' => $routing->getKey()]);
    QuoteItem::factory()->create(['quote_id' => $quote->getKey(), 'description' => 'Sawn timber', 'quantity' => 100, 'unit_price' => 185.00, 'line_total' => Quote::lineTotal(100, 185.00)]);
    $quote->load('items')->recalculateTotals()->save();
    app(QuoteService::class)->accept($quote, $buyer);
    $order = Order::where('quote_id', $quote->getKey())->firstOrFail()->fresh();

    $dispute = app(DisputeService::class)->open($order, $buyer, DisputeCategory::Quality, 'Grade mismatch.');
    $dispute->forceFill(['status' => $status])->save();

    return $dispute;
}

it('returns exactly the seven integer counters for a super admin', function () {
    $staff = staffAdminUser('super_admin');

    VerificationRequest::factory()->count(2)->create();
    VerificationRequest::factory()->inReview()->create();
    VerificationRequest::factory()->approved()->create();            // not open
    CompanyDocument::factory()->count(3)->create();
    CompanyDocument::factory()->approved()->create();                 // not pending
    $user = User::factory()->create();
    foreach ([SupportTicketStatus::Open, SupportTicketStatus::Open, SupportTicketStatus::Closed] as $i => $status) {
        SupportTicket::create([
            'reference' => 'TCK-DASH-'.$i, 'user_id' => $user->id, 'subject' => 'x',
            'category' => SupportTicketCategory::Other, 'status' => $status, 'last_activity_at' => now(),
        ]);
    }
    staffDashDispute(DisputeStatus::Opened);
    staffDashDispute(DisputeStatus::Resolved);                        // not open
    VerificationBadge::factory()->count(2)->create(['valid_until' => now()->addDays(10)->toDateString()]);
    VerificationBadge::factory()->create(['valid_until' => now()->addDays(90)->toDateString()]); // not expiring soon
    Rfq::factory()->verified()->count(2)->create();
    Rfq::factory()->create();                                         // unverified e-mail
    Rfq::factory()->approved()->create();                             // not new
    foreach ([ReportStatus::Open, ReportStatus::Open, ReportStatus::Dismissed] as $status) {
        ContentReport::create(['reporter_id' => User::factory()->create()->id, 'reportable_type' => 'user', 'reportable_id' => $user->id, 'reason' => 'spam', 'status' => $status]);
    }

    $response = $this->getJson('/api/v1/staff/dashboard', staffAdminBearer($staff))->assertOk();

    expect(array_keys($response->json('data')))->toBe([
        'pending_verifications', 'pending_documents', 'open_tickets', 'open_disputes', 'expiring_badges', 'rfqs_to_triage', 'open_reports',
    ]);
    $response->assertJsonPath('data.pending_verifications', 3)
        ->assertJsonPath('data.pending_documents', 3)
        ->assertJsonPath('data.open_tickets', 2)
        ->assertJsonPath('data.open_disputes', 1)
        ->assertJsonPath('data.expiring_badges', 2)
        ->assertJsonPath('data.rfqs_to_triage', 2)
        ->assertJsonPath('data.open_reports', 2);

    foreach ($response->json('data') as $value) {
        expect($value)->toBeInt();
    }
});

it('returns null for sections the caller cannot access and integers for the rest', function () {
    // moderator: support.manage, products.manage, inquiries.review, companies.view, agent-submissions.moderate
    $staff = staffAdminUser('moderator');
    CompanyDocument::factory()->create();
    VerificationRequest::factory()->create();
    ContentReport::create(['reporter_id' => User::factory()->create()->id, 'reportable_type' => 'user', 'reportable_id' => $staff->id, 'reason' => 'spam']);

    $this->getJson('/api/v1/staff/dashboard', staffAdminBearer($staff))
        ->assertOk()
        ->assertJsonPath('data.pending_verifications', 1)
        ->assertJsonPath('data.pending_documents', null)
        ->assertJsonPath('data.open_tickets', 0)
        ->assertJsonPath('data.open_disputes', null)
        ->assertJsonPath('data.expiring_badges', 0)
        ->assertJsonPath('data.rfqs_to_triage', null)
        ->assertJsonPath('data.open_reports', 1);
});

it('uses a bounded number of queries', function () {
    $staff = staffAdminUser('super_admin');
    $headers = staffAdminBearer($staff);

    $this->getJson('/api/v1/staff/dashboard', $headers)->assertOk(); // warm caches (roles/permissions)

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->getJson('/api/v1/staff/dashboard', $headers)->assertOk();
    $empty = count(DB::getQueryLog());

    CompanyDocument::factory()->count(5)->create();
    VerificationRequest::factory()->count(5)->create();
    DB::flushQueryLog();
    $this->getJson('/api/v1/staff/dashboard', $headers)->assertOk();

    expect(count(DB::getQueryLog()))->toBe($empty)->and($empty)->toBeLessThanOrEqual(15);
});

<?php

use App\Enums\DocumentStatus;
use App\Models\Company;
use App\Models\CompanyDocument;
use App\Models\DocumentAccessLog;
use App\Models\DocumentType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/StaffAdminHelpers.php';

beforeEach(fn () => staffAdminSeed());

it('lists pending documents paginated, filterable by status, with bounded queries', function () {
    $staff = staffAdminUser('verification_officer');
    CompanyDocument::factory()->count(3)->create();
    CompanyDocument::factory()->approved()->count(2)->create();
    $headers = staffAdminBearer($staff);

    $this->getJson('/api/v1/staff/documents?status=pending&per_page=2', $headers)
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.total', 3)
        ->assertJsonStructure(['data' => [['id', 'company', 'type', 'status', 'expiry']]]);

    // Default is pending.
    $this->getJson('/api/v1/staff/documents', $headers)->assertOk()->assertJsonPath('meta.total', 3);
    $this->getJson('/api/v1/staff/documents?status=approved', $headers)->assertOk()->assertJsonPath('meta.total', 2);
    $this->getJson('/api/v1/staff/documents?status=nope', $headers)->assertStatus(422);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->getJson('/api/v1/staff/documents?per_page=50', $headers)->assertOk();
    $few = count(DB::getQueryLog());

    CompanyDocument::factory()->count(12)->create();
    DB::flushQueryLog();
    $this->getJson('/api/v1/staff/documents?per_page=50', $headers)->assertOk();
    expect(count(DB::getQueryLog()))->toBe($few);
});

it('streams the file and logs the access via DocumentService', function () {
    Storage::fake('documents');
    $staff = staffAdminUser('verification_officer');
    $doc = CompanyDocument::factory()->create(['storage_path' => 'companies/1/documents/permit.pdf', 'original_filename' => 'permit.pdf']);
    Storage::disk('documents')->put('companies/1/documents/permit.pdf', 'PDF-BYTES');

    $response = $this->get("/api/v1/staff/documents/{$doc->id}/download", staffAdminBearer($staff));

    $response->assertOk();
    expect($response->streamedContent())->toBe('PDF-BYTES')
        ->and($response->headers->get('content-disposition'))->toContain('permit.pdf');

    $log = DocumentAccessLog::query()->where('company_document_id', $doc->id)->first();
    expect($log)->not->toBeNull()->and($log->user_id)->toBe($staff->id)->and($log->action)->toBe('download');
});

it('returns a clean 404 (not a 500) when the document file is missing, without logging access', function () {
    Storage::fake('documents');
    $staff = staffAdminUser('admin');
    $doc = CompanyDocument::factory()->create(['storage_path' => 'companies/1/documents/gone.pdf']);

    $this->getJson("/api/v1/staff/documents/{$doc->id}/download", staffAdminBearer($staff))
        ->assertNotFound()
        ->assertJsonPath('error.code', 'document_file_missing');

    expect(DocumentAccessLog::query()->where('company_document_id', $doc->id)->exists())->toBeFalse();
});

it('returns 404 for an unknown document', function () {
    $staff = staffAdminUser('admin');

    $this->getJson('/api/v1/staff/documents/999999/download', staffAdminBearer($staff))->assertNotFound();
});

it('approves a pending document with the staff actor logged', function () {
    $staff = staffAdminUser('verification_officer');
    $doc = CompanyDocument::factory()->create();

    $this->postJson("/api/v1/staff/documents/{$doc->id}/approve", [], staffAdminBearer($staff))
        ->assertOk()->assertJsonPath('data.status', 'approved');

    $fresh = $doc->fresh();
    expect($fresh->status)->toBe(DocumentStatus::Approved)->and($fresh->reviewed_by)->toBe($staff->id);
    $log = Activity::query()->where('event', 'document_approved')->where('subject_id', $doc->id)->first();
    expect($log)->not->toBeNull()->and($log->causer_id)->toBe($staff->id);
});

it('requires an expiry date to approve a type that needs one', function () {
    $staff = staffAdminUser('verification_officer');
    $type = DocumentType::factory()->create(['requires_expiry' => true]);
    $doc = CompanyDocument::factory()->create(['document_type_id' => $type->id]);
    $headers = staffAdminBearer($staff);

    $this->postJson("/api/v1/staff/documents/{$doc->id}/approve", [], $headers)
        ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['expiry_date']]]);
    expect($doc->fresh()->status)->toBe(DocumentStatus::Pending);

    $expiry = now()->addYear()->toDateString();
    $this->postJson("/api/v1/staff/documents/{$doc->id}/approve", ['expiry_date' => $expiry], $headers)
        ->assertOk()->assertJsonPath('data.expiry', $expiry);
});

it('rejects and requests correction with a reason, logged', function () {
    $staff = staffAdminUser('admin');
    $a = CompanyDocument::factory()->create();
    $b = CompanyDocument::factory()->create();
    $headers = staffAdminBearer($staff);

    $this->postJson("/api/v1/staff/documents/{$a->id}/reject", ['reason' => 'The scan is unreadable.'], $headers)
        ->assertOk()->assertJsonPath('data.status', 'rejected')->assertJsonPath('data.rejection_reason', 'The scan is unreadable.');
    $this->postJson("/api/v1/staff/documents/{$b->id}/needs-correction", ['reason' => 'Upload the full signed page.'], $headers)
        ->assertOk()->assertJsonPath('data.status', 'needs_correction');

    expect(Activity::query()->where('event', 'document_rejected')->where('causer_id', $staff->id)->where('subject_id', $a->id)->exists())->toBeTrue();
    expect(Activity::query()->where('event', 'document_needs_correction')->where('causer_id', $staff->id)->where('subject_id', $b->id)->exists())->toBeTrue();
});

it('requires a reason for reject and needs-correction', function (string $action) {
    $staff = staffAdminUser('admin');
    $doc = CompanyDocument::factory()->create();
    $headers = staffAdminBearer($staff);

    $this->postJson("/api/v1/staff/documents/{$doc->id}/{$action}", [], $headers)
        ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['reason']]]);
    $this->postJson("/api/v1/staff/documents/{$doc->id}/{$action}", ['reason' => 'tiny'], $headers)->assertStatus(422);

    expect($doc->fresh()->status)->toBe(DocumentStatus::Pending);
})->with(['reject', 'needs-correction']);

it('returns 422 invalid_transition when the document is no longer pending', function (string $action, array $payload) {
    $staff = staffAdminUser('admin');
    $doc = CompanyDocument::factory()->approved()->create();

    $this->postJson("/api/v1/staff/documents/{$doc->id}/{$action}", $payload, staffAdminBearer($staff))
        ->assertStatus(422)->assertJsonPath('error.code', 'invalid_transition');

    expect($doc->fresh()->status)->toBe(DocumentStatus::Approved);
})->with([
    ['approve', []],
    ['reject', ['reason' => 'A sufficiently long reason.']],
    ['needs-correction', ['reason' => 'A sufficiently long reason.']],
]);

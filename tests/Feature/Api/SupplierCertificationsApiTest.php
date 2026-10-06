<?php

use App\Enums\DocumentStatus;
use App\Enums\DocumentVisibility;
use App\Models\Company;
use App\Models\CompanyDocument;
use App\Models\DocumentType;
use Illuminate\Support\Facades\DB;

function certType(string $key, string $name = 'Type'): DocumentType
{
    return DocumentType::firstOrCreate(['key' => $key], ['name' => $name, 'is_active' => true, 'sort_order' => 0]);
}

function certDoc(Company $company, string $key, array $attrs = []): CompanyDocument
{
    return CompanyDocument::factory()->create(array_merge([
        'company_id' => $company->id,
        'document_type_id' => certType($key)->id,
        'status' => DocumentStatus::Approved,
    ], $attrs));
}

it('is public and returns the data envelope with the item shape', function () {
    $company = Company::factory()->publiclyVisible()->create();
    certDoc($company, 'cites_permit', [
        'issue_date' => '2026-01-01', 'expiry_date' => now()->addYear()->toDateString(),
        'sigif_fields' => ['issuer' => 'MINFOF', 'certificate_number' => 'CT-77'],
    ]);

    $res = $this->getJson("/api/v1/companies/{$company->slug}/certifications")->assertOk();

    expect($res->json('data'))->toHaveCount(1)
        ->and($res->json('data.0'))->toHaveKeys(['id', 'type', 'type_label', 'issuer', 'certificate_number', 'valid_from', 'valid_until', 'status', 'verify_url', 'file_url'])
        ->and($res->json('data.0.type'))->toBe('cites')
        ->and($res->json('data.0.issuer'))->toBe('MINFOF')
        ->and($res->json('data.0.certificate_number'))->toBe('CT-77')
        ->and($res->json('data.0.valid_from'))->toBe('2026-01-01')
        ->and($res->json('data.0.status'))->toBe('valid')
        ->and($res->json('data.0.verify_url'))->toContain($company->slug)
        ->and($res->json('data.0.file_url'))->toBeNull();
});

it('lists only approved certification documents', function () {
    $company = Company::factory()->publiclyVisible()->create();
    $ok = certDoc($company, 'legality_certificate');
    certDoc($company, 'legality_certificate', ['status' => DocumentStatus::Pending]);
    certDoc($company, 'legality_certificate', ['status' => DocumentStatus::Rejected]);
    certDoc($company, 'legality_certificate', ['status' => DocumentStatus::NeedsCorrection]);
    certDoc($company, 'legality_certificate', ['visibility' => DocumentVisibility::AdminOnly]);
    certDoc($company, 'tax_clearance'); // not certification-like
    certDoc(Company::factory()->publiclyVisible()->create(), 'legality_certificate'); // other company

    $ids = collect($this->getJson("/api/v1/companies/{$company->slug}/certifications")->assertOk()->json('data'))->pluck('id');

    expect($ids->all())->toBe([$ok->id]);
});

it('maps status from validity dates', function () {
    $company = Company::factory()->publiclyVisible()->create();
    $valid = certDoc($company, 'iso', ['expiry_date' => now()->addDays(200)->toDateString()]);
    $expiring = certDoc($company, 'flegt', ['expiry_date' => now()->addDays(10)->toDateString()]);
    $expired = certDoc($company, 'cites_permit', ['expiry_date' => now()->subDay()->toDateString()]);

    $byId = collect($this->getJson("/api/v1/companies/{$company->slug}/certifications")->json('data'))->keyBy('id');

    expect($byId[$valid->id]['status'])->toBe('valid')->and($byId[$valid->id]['type'])->toBe('iso')
        ->and($byId[$expiring->id]['status'])->toBe('expiring')->and($byId[$expiring->id]['type'])->toBe('flegt')
        ->and($byId[$expired->id]['status'])->toBe('expired');
});

it('does not guess fsc vs pefc for a combined type and leaves unknown fields null', function () {
    $company = Company::factory()->publiclyVisible()->create();
    certDoc($company, 'fsc_pefc');

    $item = $this->getJson("/api/v1/companies/{$company->slug}/certifications")->json('data.0');

    expect($item['type'])->toBe('other')->and($item['type_label'])->toBe('FSC / PEFC')
        ->and($item['issuer'])->toBeNull()->and($item['certificate_number'])->toBeNull();
});

it('404s for unknown and hidden companies with the error envelope', function () {
    $hidden = Company::factory()->create();
    certDoc($hidden, 'cites_permit');

    $this->getJson('/api/v1/companies/nope-nope/certifications')->assertNotFound()
        ->assertJsonStructure(['error' => ['code', 'message']]);
    $this->getJson("/api/v1/companies/{$hidden->slug}/certifications")->assertNotFound();
});

it('never leaks a private storage path', function () {
    $company = Company::factory()->publiclyVisible()->create();
    $doc = certDoc($company, 'cites_permit', ['storage_path' => 'companies/secret/abc.pdf', 'original_filename' => 'secret-file.pdf']);

    $json = $this->getJson("/api/v1/companies/{$company->slug}/certifications")->assertOk()->getContent();

    expect($json)->not->toContain('companies\/secret')->not->toContain('secret-file')->not->toContain($doc->checksum_sha256);
});

it('keeps the query count bounded', function () {
    $company = Company::factory()->publiclyVisible()->create();
    foreach (range(1, 8) as $i) {
        certDoc($company, 'cites_permit');
    }

    DB::enableQueryLog();
    $this->getJson("/api/v1/companies/{$company->slug}/certifications")->assertOk()->assertJsonCount(8, 'data');
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($queries)->toBeLessThan(8);
});

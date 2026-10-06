<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\DocumentStatus;
use App\Enums\DocumentVisibility;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\SupplierCertificationResource;
use App\Models\Company;
use App\Models\CompanyDocument;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Public certifications of a supplier, for the mobile app. Visibility is the
 * same Company::publiclyVisible() rule as GET /suppliers/{slug}. Only APPROVED
 * company documents of certification-like types are listed (expired ones stay
 * in, flagged `expired`); admin-only documents never are. One query for the
 * documents (joined to document_types, no per-row lookups).
 */
class SupplierCertificationController extends Controller
{
    public function index(string $slug): AnonymousResourceCollection
    {
        $company = Company::publiclyVisible()->where('slug', $slug)->select(['id', 'slug'])->firstOrFail();

        $documents = CompanyDocument::query()
            ->join('document_types', 'document_types.id', '=', 'company_documents.document_type_id')
            ->where('company_documents.company_id', $company->id)
            ->where('company_documents.status', DocumentStatus::Approved->value)
            ->where('company_documents.visibility', '!=', DocumentVisibility::AdminOnly->value)
            ->whereIn('document_types.key', SupplierCertificationResource::certificationKeys())
            ->select([
                'company_documents.*',
                'document_types.key as type_key',
                'document_types.name as type_name',
            ])
            ->orderByDesc('company_documents.issue_date')
            ->orderByDesc('company_documents.id')
            ->get();

        $slugForUrl = $company->slug;

        return SupplierCertificationResource::collection(
            $documents->each(fn (CompanyDocument $d) => $d->setAttribute('company_slug', $slugForUrl)),
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Staff;

use App\Actions\Documents\ApproveDocument;
use App\Actions\Documents\RejectDocument;
use App\Actions\Documents\RequestDocumentCorrection;
use App\Enums\DocumentStatus;
use App\Exceptions\Api\ApiException;
use App\Http\Requests\Api\V1\Staff\StaffApproveDocumentRequest;
use App\Http\Requests\Api\V1\Staff\StaffReasonRequest;
use App\Models\CompanyDocument;
use App\Services\DocumentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Staff compliance-document review for the mobile app — the API twin of the
 * Company Documents admin table (CompanyDocumentsTable). Review actions are
 * offered only for PENDING documents (the same visibility rule as the admin),
 * run through the App\Actions\Documents review actions (VerificationService,
 * which activity-logs with the staff actor) and download goes through
 * DocumentService::download(), which records the access in
 * document_access_logs. All endpoints need `documents.review`.
 */
class StaffDocumentController extends StaffAdminController
{
    public function index(Request $request): JsonResponse
    {
        $this->requirePermission($request, 'documents.review');

        $request->validate([
            'status' => ['nullable', Rule::enum(DocumentStatus::class)],
            'per_page' => ['nullable', 'integer', 'min:1'],
        ]);

        $page = CompanyDocument::query()
            ->with(['company:id,legal_name,trade_name', 'documentType:id,name'])
            ->where('status', $request->query('status', DocumentStatus::Pending->value))
            ->orderBy('created_at')->orderBy('id')
            ->paginate($this->perPage($request));

        return $this->paginated($page, fn (CompanyDocument $d): array => $this->present($d));
    }

    public function download(Request $request, int $id, DocumentService $documents): StreamedResponse
    {
        $this->requirePermission($request, 'documents.review');

        $document = CompanyDocument::query()->findOrFail($id);

        // Clean 404 (never a 500) when the file is gone from storage — and no
        // access is logged for a download that never happened.
        $disk = Storage::disk($document->disk ?: DocumentService::DISK);
        if (blank($document->storage_path) || ! $disk->exists($document->storage_path)) {
            throw new ApiException(404, 'document_file_missing', 'The file for this document is not available.');
        }

        return $documents->download($document, $request->user());
    }

    public function approve(StaffApproveDocumentRequest $request, int $id, ApproveDocument $action): JsonResponse
    {
        $this->requirePermission($request, 'documents.review');
        $document = $this->pending($id, 'approve');

        $action->execute($document, $request->user(), $request->validated('expiry_date'));

        return $this->respond($document, 'Document approved.');
    }

    public function reject(StaffReasonRequest $request, int $id, RejectDocument $action): JsonResponse
    {
        $this->requirePermission($request, 'documents.review');
        $document = $this->pending($id, 'reject');

        $action->execute($document, $request->validated('reason'), $request->user());

        return $this->respond($document, 'Document rejected.');
    }

    public function needsCorrection(StaffReasonRequest $request, int $id, RequestDocumentCorrection $action): JsonResponse
    {
        $this->requirePermission($request, 'documents.review');
        $document = $this->pending($id, 'request a correction for');

        $action->execute($document, $request->validated('reason'), $request->user());

        return $this->respond($document, 'Correction requested.');
    }

    private function pending(int $id, string $verb): CompanyDocument
    {
        $document = CompanyDocument::query()->findOrFail($id);

        if ($document->status !== DocumentStatus::Pending) {
            throw $this->invalidTransition("Cannot {$verb} a document that is {$document->status->value}.");
        }

        return $document;
    }

    private function respond(CompanyDocument $document, string $message): JsonResponse
    {
        return response()->json([
            'message' => $message,
            'data' => $this->present($document->refresh()->load(['company:id,legal_name,trade_name', 'documentType:id,name'])),
        ]);
    }

    /** @return array<string, mixed> */
    private function present(CompanyDocument $d): array
    {
        return [
            'id' => $d->getKey(),
            'company_id' => $d->company_id,
            'company' => $d->company?->legal_name,
            'type' => $d->documentType?->name,
            'status' => $d->status->value,
            'expiry' => $d->expiry_date?->toDateString(),
            'original_filename' => $d->original_filename,
            'mime_type' => $d->mime_type,
            'file_size' => $d->file_size,
            'rejection_reason' => $d->rejection_reason,
            'uploaded_at' => $d->created_at?->toIso8601String(),
        ];
    }
}

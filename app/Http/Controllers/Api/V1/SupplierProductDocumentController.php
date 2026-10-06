<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\Product;
use App\Services\SupplierApiScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Per-product compliance documents over token auth â€” the API counterpart of
 * the exporter panel's Products\RelationManagers\DocumentsRelationManager.
 *
 * Rows live on the shared polymorphic `documents` store (owner = the
 * Product), files on the private `documents` disk under `products/documents`
 * with an unguessable name; the same kinds, types (PDF/JPG/PNG) and 10 MB
 * limit as the panel form. `verification_status` is never writable here.
 * `storage_path`/`disk` are never returned: the app downloads a file through
 * the authenticated `download` route (a Sanctum bearer cannot use the
 * session-only web routes), which re-checks the product belongs to the
 * caller's company.
 *
 * Deleting is a soft delete (the Document hash chain keeps its history); the
 * file stays on the private disk.
 */
class SupplierProductDocumentController extends Controller
{
    /** Same keys as the panel's "Document type" select. */
    public const KINDS = [
        'datasheet' => 'Product datasheet',
        'legal_origin' => 'Proof of legal origin',
        'fsc_pefc' => 'FSC / PEFC certificate',
        'phytosanitary' => 'Phytosanitary certificate',
        'other' => 'Other',
    ];

    /** Mobile-app aliases accepted on upload; stored under the canonical kind. */
    public const KIND_ALIASES = [
        'legality' => 'legal_origin',
        'certificate' => 'fsc_pefc',
    ];

    public function __construct(private readonly SupplierApiScope $scope) {}

    public function index(Request $request, int|string $product): JsonResponse
    {
        $record = $this->scope->product($request->user(), $product);

        return response()->json([
            'data' => $record->documents()->latest('id')->get()->map(fn (Document $d) => $this->payload($record, $d))->values(),
            'meta' => ['kinds' => collect(self::KINDS)->map(fn ($label, $key) => ['value' => $key, 'label' => $label])->values(), 'aliases' => self::KIND_ALIASES],
        ]);
    }

    public function store(Request $request, int|string $product): JsonResponse
    {
        $record = $this->scope->product($request->user(), $product);
        SupplierProductController::assertCanManage($request, $record);

        $data = $request->validate([
            'kind' => ['required', 'string', Rule::in([...array_keys(self::KINDS), ...array_keys(self::KIND_ALIASES)])],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'mimetypes:application/pdf,image/jpeg,image/png', 'max:10240'],
            'issued_at' => ['nullable', 'date', 'before_or_equal:today'],
            'expires_at' => ['nullable', 'date', 'after_or_equal:issued_at'],
            'issuer' => ['nullable', 'string', 'max:190'],
        ]);

        $file = $request->file('file');
        $path = $file->store('products/documents', 'documents');
        $name = basename(str_replace('\\', '/', (string) $file->getClientOriginalName()));

        $document = $record->documents()->create([
            'type' => self::KIND_ALIASES[$data['kind']] ?? $data['kind'],
            'original_filename' => mb_substr(preg_replace('/[^\w \-.()]+/u', '_', $name) ?: 'document', 0, 250),
            'disk' => 'documents',
            'storage_path' => $path,
            'mime_type' => (string) $file->getMimeType(),
            'file_size' => $file->getSize(),
            'issued_at' => $data['issued_at'] ?? null,
            'expires_at' => $data['expires_at'] ?? null,
            'issuer' => $data['issuer'] ?? null,
            'uploaded_by' => $request->user()->getKey(),
        ]);

        return response()->json(['data' => $this->payload($record, $document)], 201);
    }

    public function download(Request $request, int|string $product, int $document): StreamedResponse
    {
        $record = $this->scope->product($request->user(), $product);
        $row = $record->documents()->findOrFail($document);

        abort_unless(Storage::disk($row->disk)->exists($row->storage_path), 404);

        return Storage::disk($row->disk)->download($row->storage_path, $row->original_filename);
    }

    public function destroy(Request $request, int|string $product, int $document): JsonResponse
    {
        $record = $this->scope->product($request->user(), $product);
        SupplierProductController::assertCanManage($request, $record);

        $record->documents()->findOrFail($document)->delete();

        return response()->json(['message' => 'Document deleted.']);
    }

    /** @return array<string, mixed> */
    private function payload(Product $product, Document $d): array
    {
        return [
            'id' => $d->id,
            'kind' => $d->type,
            'kind_label' => $d->typeLabel(),
            'original_filename' => $d->original_filename,
            'mime_type' => $d->mime_type,
            'file_size' => (int) $d->file_size,
            'issuer' => $d->issuer,
            'issued_at' => $d->issued_at?->toDateString(),
            'expires_at' => $d->expires_at?->toDateString(),
            'is_expired' => $d->isExpired(),
            'verification_status' => $d->verification_status->value,
            'uploaded_at' => $d->created_at?->toIso8601String(),
            'download_path' => "supplier/products/{$product->getKey()}/documents/{$d->getKey()}/download",
        ];
    }
}

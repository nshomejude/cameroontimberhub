<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\Api\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\DisputeResource;
use App\Models\Dispute;
use App\Models\Order;
use App\Services\DisputeNotifier;
use App\Services\DisputeService;
use App\Services\SupplierApiScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use RuntimeException;

/**
 * Seller side of the Dispute Resolution workflow (blueprint §64) over token
 * auth — the supplier counterpart of the buyer's `orders/{order}/disputes`
 * API (DisputeController). The order is resolved through SupplierApiScope, so
 * a dispute on another company's order is a 404, never a 403.
 *
 * Writes reuse DisputeService (same party/status guards, same private
 * `documents` disk, PDF/JPG/PNG/WEBP, 15 MB per file as the buyer endpoint)
 * and DisputeNotifier for the other party. Unlike the buyer endpoints (which
 * answer a refused write with 409 `dispute_not_actionable`), a write the
 * dispute's current state refuses is 422 `dispute_not_actionable` here.
 */
class SupplierDisputeController extends Controller
{
    public const MAX_FILES = 5;

    private const WITH = ['evidence.submittedByUser', 'evidence.submittedByCompany', 'messages.user', 'messages.company', 'raisedByUser', 'raisedByCompany', 'respondentCompany'];

    public function __construct(
        private readonly SupplierApiScope $scope,
        private readonly DisputeService $disputes,
        private readonly DisputeNotifier $notifier,
    ) {}

    public function index(Request $request, string $reference): AnonymousResourceCollection
    {
        $order = $this->scope->order($request->user(), $reference);

        $disputes = Dispute::query()
            ->where('order_id', $order->getKey())
            ->with(['raisedByUser', 'raisedByCompany', 'respondentCompany'])
            ->orderByDesc('id')
            ->get()
            ->each(fn (Dispute $d) => $d->setRelation('order', $order));

        return DisputeResource::collection($disputes);
    }

    public function show(Request $request, string $reference, int $dispute): JsonResponse
    {
        [, $model] = $this->resolve($request, $reference, $dispute);

        return response()->json(['data' => new DisputeResource($model->load(self::WITH))]);
    }

    public function message(Request $request, string $reference, int $dispute): JsonResponse
    {
        [, $model] = $this->resolve($request, $reference, $dispute);

        $data = $request->validate(['body' => ['required', 'string', 'max:4000']]);

        try {
            $this->disputes->reply($model, $request->user(), $data['body']);
        } catch (RuntimeException $e) {
            throw new ApiException(422, 'dispute_not_actionable', $e->getMessage());
        }

        $this->notifier->replied($model, $request->user(), $data['body']);

        return response()->json([
            'message' => 'Response sent.',
            'data' => new DisputeResource($model->refresh()->load(self::WITH)),
        ], 201);
    }

    public function evidence(Request $request, string $reference, int $dispute): JsonResponse
    {
        [, $model] = $this->resolve($request, $reference, $dispute);

        $data = $request->validate([
            'description' => ['nullable', 'string', 'max:2000'],
            'files' => ['required', 'array', 'min:1', 'max:'.self::MAX_FILES],
            'files.*' => [
                'file',
                'mimes:'.implode(',', DisputeService::ALLOWED_EXTENSIONS),
                'max:'.(DisputeService::MAX_BYTES / 1024),
            ],
        ]);

        $description = trim((string) ($data['description'] ?? '')) ?: 'Evidence submitted by the supplier.';

        try {
            $this->disputes->submitEvidenceFiles($model, $request->user(), $description, array_values($request->file('files')));
        } catch (RuntimeException $e) {
            throw new ApiException(422, 'dispute_not_actionable', $e->getMessage());
        }

        $this->notifier->replied($model, $request->user(), $description);

        return response()->json([
            'message' => 'Evidence submitted.',
            'data' => new DisputeResource($model->refresh()->load(self::WITH)),
        ], 201);
    }

    /** @return array{0: Order, 1: Dispute} */
    private function resolve(Request $request, string $reference, int $dispute): array
    {
        $order = $this->scope->order($request->user(), $reference);

        /** @var Dispute $model */
        $model = Dispute::query()->where('order_id', $order->getKey())->findOrFail($dispute);
        $model->setRelation('order', $order);

        return [$order, $model];
    }
}

<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\Api\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\SupplierProductResource;
use App\Models\Product;
use App\Models\ProductImage;
use App\Services\SupplierApiScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Product photo gallery over token auth.
 *
 * Every photo is a `product_images` row; `products.primary_image_path` is
 * kept equal to the primary row's path so the web code (and the public
 * resources) keep working. Uploads ADD a photo (the first one becomes
 * primary) and are capped by the company plan (`Company::maxGalleryImages()`,
 * the `max_gallery` plan feature) with `422 gallery_limit_reached`.
 *
 * `{image}` is a numeric id of one of THIS product's rows; the legacy alias
 * `primary` still resolves to the current primary row for older app builds.
 * Validation mirrors the web form: real images, jpg/png/webp, max 5 MB; the
 * file is stored under an unguessable name on the public disk.
 */
class SupplierProductImageController extends Controller
{
    public function __construct(private readonly SupplierApiScope $scope) {}

    public function store(Request $request, int|string $product): JsonResponse
    {
        $record = $this->scope->product($request->user(), $product);
        SupplierProductController::assertCanManage($request, $record);

        $request->validate([
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'alt' => ['nullable', 'string', 'max:255'],
            'is_primary' => ['nullable', 'boolean'],
        ]);

        DB::transaction(function () use ($request, $record) {
            // Serialise concurrent uploads so the plan limit cannot be raced.
            Product::query()->whereKey($record->id)->lockForUpdate()->first();
            $record->refresh();
            $record->materializePrimaryImage();

            $limit = $record->company->maxGalleryImages();
            if ($record->images()->count() >= $limit) {
                throw new ApiException(422, 'gallery_limit_reached', "Your plan allows up to {$limit} photos per product. Remove a photo or upgrade your plan to add more.");
            }

            $path = $request->file('image')->store('products', 'public');
            $max = $record->images()->reorder()->max('sort_order');

            $image = $record->images()->create([
                'path' => $path,
                'alt' => $request->input('alt'),
                'sort_order' => $max === null ? 1 : max(1, (int) $max + 1),
                'is_primary' => false,
            ]);

            if (blank($record->primary_image_path) || $request->boolean('is_primary')) {
                $record->setPrimaryImage($image);
            }
        });

        return $this->respond($record, 'Image uploaded.', 201);
    }

    public function destroy(Request $request, int|string $product, string $image): JsonResponse
    {
        $record = $this->scope->product($request->user(), $product);
        SupplierProductController::assertCanManage($request, $record);

        $path = null;
        DB::transaction(function () use ($record, $image, &$path) {
            Product::query()->whereKey($record->id)->lockForUpdate()->first();
            $record->refresh();
            $row = $this->resolve($record, $image);
            $wasPrimary = $row->is_primary || $row->path === $record->primary_image_path;
            $path = $row->path;
            $row->delete();

            if ($wasPrimary) {
                $record->setPrimaryImage($record->images()->reorder()->orderBy('sort_order')->orderBy('id')->first());
            }
        });

        // Only remove the file when nothing still points at it.
        if (! ProductImage::query()->where('path', $path)->exists() && $record->fresh()->primary_image_path !== $path) {
            $this->deleteFile($path);
        }

        return $this->respond($record, 'Image removed.');
    }

    public function primary(Request $request, int|string $product, string $image): JsonResponse
    {
        $record = $this->scope->product($request->user(), $product);
        SupplierProductController::assertCanManage($request, $record);

        DB::transaction(function () use ($record, $image) {
            Product::query()->whereKey($record->id)->lockForUpdate()->first();
            $record->refresh();
            $record->setPrimaryImage($this->resolve($record, $image));
        });

        return $this->respond($record, 'Primary image updated.');
    }

    public function reorder(Request $request, int|string $product): JsonResponse
    {
        $record = $this->scope->product($request->user(), $product);
        SupplierProductController::assertCanManage($request, $record);

        $data = $request->validate(['ids' => ['required', 'array', 'max:100'], 'ids.*' => ['required']]);

        DB::transaction(function () use ($record, $data) {
            Product::query()->whereKey($record->id)->lockForUpdate()->first();
            $record->refresh();
            $record->materializePrimaryImage();

            $rows = $record->images()->reorder()->orderBy('sort_order')->orderBy('id')->get();
            $primaryId = $rows->first(fn ($r) => $r->path === $record->primary_image_path)?->id;
            $owned = $rows->pluck('id')->map(fn ($id) => (string) $id);

            $ids = collect($data['ids'])
                ->map(fn ($id) => (string) ($id === 'primary' ? $primaryId : $id))
                ->filter(fn ($id) => $id !== '')
                ->unique()
                ->values();

            if ($ids->diff($owned)->isNotEmpty()) {
                throw new ApiException(422, 'validation_failed', 'Unknown image id.', ['ids' => ['One or more ids are not images of this product.']]);
            }

            // Listed ids first, in the given order; unlisted keep their order after.
            $ordered = $ids->merge($owned->diff($ids))->values();
            foreach ($ordered as $position => $id) {
                ProductImage::query()->whereKey((int) $id)->update(['sort_order' => $position + 1]);
            }
        });

        return $this->respond($record, 'Images reordered.');
    }

    private function resolve(Product $record, string $image): ProductImage
    {
        $record->materializePrimaryImage();

        if ($image === 'primary') {
            $row = $record->images()->reorder()->where('path', (string) $record->primary_image_path)->orderBy('id')->first();
        } else {
            $row = ctype_digit($image) ? $record->images()->whereKey((int) $image)->first() : null;
        }

        return $row ?? throw new ApiException(404, 'not_found', 'Image not found.');
    }

    private function respond(Product $record, string $message, int $status = 200): JsonResponse
    {
        return response()->json([
            'message' => $message,
            'data' => new SupplierProductResource($record->fresh()->load(['species', 'images'])),
        ], $status);
    }

    private function deleteFile(?string $path): void
    {
        if (filled($path) && ! str_starts_with((string) $path, 'http') && ! str_starts_with(ltrim((string) $path, '/'), 'img/')) {
            Storage::disk('public')->delete($path);
        }
    }
}

<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\Api\ApiException;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\CompanyGallery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Add / remove ONE gallery (portfolio) image of the caller's own company —
 * the incremental counterpart of the exporter panel's Gallery repeater (whose
 * full-replace twin is PATCH company {gallery: [...]}). Rows are
 * CompanyGallery, the same ones /companies/{slug}/portfolio lists when
 * `is_portfolio` is true.
 *
 * Plan cap: Company::maxGalleryImages() (the `max_gallery` plan feature),
 * enforced under a company row lock with `422 gallery_limit_reached`.
 * Images are re-encoded through GD (max 1600 px on the long side, EXIF
 * stripped, JPEG) and stored on the `public` disk under an unguessable name.
 */
class CompanyGalleryController extends Controller
{
    public const MAX_EDGE = 1600;

    /** The caller's own company gallery, in display order, capped at 100 items. */
    public function index(Request $request): JsonResponse
    {
        $company = $request->user()->companies()->firstOrFail();

        $items = $company->gallery()->reorder()->orderBy('sort_order')->orderBy('id')->limit(100)->get();

        return response()->json(['data' => $items->map(fn (CompanyGallery $g) => $this->payload($g))->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $company = $request->user()->companies()->firstOrFail();

        $data = $request->validate([
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'caption' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_portfolio' => ['nullable', 'boolean'],
            'completed_on' => ['nullable', 'date', 'before_or_equal:today'],
            'materials_used' => ['nullable', 'string', 'max:255'],
        ]);

        $bytes = $this->render($request->file('image'));
        $path = 'companies/gallery/'.Str::random(40).'.jpg';

        try {
            $item = DB::transaction(function () use ($company, $data, $request, $bytes, $path) {
                // Serialise concurrent uploads so the plan limit cannot be raced.
                Company::query()->whereKey($company->getKey())->lockForUpdate()->first();

                $limit = $company->maxGalleryImages();
                if ($company->gallery()->count() >= $limit) {
                    throw new ApiException(422, 'gallery_limit_reached', "Your plan allows up to {$limit} gallery images. Remove an image or upgrade your plan to add more.");
                }

                $max = $company->gallery()->reorder()->max('sort_order');
                Storage::disk('public')->put($path, $bytes);

                return $company->gallery()->create([
                    'image_path' => $path,
                    'caption' => $data['caption'] ?? null,
                    'description' => $data['description'] ?? null,
                    'is_portfolio' => $request->boolean('is_portfolio'),
                    'completed_on' => $data['completed_on'] ?? null,
                    'materials_used' => $data['materials_used'] ?? null,
                    'sort_order' => $max === null ? 1 : ((int) $max) + 1,
                ]);
            });
        } catch (ApiException $e) {
            Storage::disk('public')->delete($path);

            throw $e;
        } catch (RuntimeException $e) {
            // The model's own creating-hook cap (defence in depth).
            Storage::disk('public')->delete($path);

            throw new ApiException(422, 'gallery_limit_reached', $e->getMessage());
        } catch (\Throwable $e) {
            Storage::disk('public')->delete($path);

            throw $e;
        }

        return response()->json(['data' => $this->payload($item)], 201);
    }

    public function destroy(Request $request, int $gallery): JsonResponse
    {
        $company = $request->user()->companies()->firstOrFail();

        /** @var CompanyGallery $item */
        $item = $company->gallery()->whereKey($gallery)->firstOrFail();
        $path = $item->image_path;
        $item->delete();

        if (! CompanyGallery::query()->where('image_path', $path)->exists()) {
            Storage::disk('public')->delete($path);
        }

        return response()->json(['message' => 'Image removed.']);
    }

    /** @return array<string, mixed> */
    private function payload(CompanyGallery $g): array
    {
        return [
            'id' => $g->id,
            'url' => Storage::disk('public')->url($g->image_path),
            'image_url' => Storage::disk('public')->url($g->image_path),
            'caption' => $g->caption,
            'description' => $g->description,
            'is_portfolio' => (bool) $g->is_portfolio,
            'materials_used' => $g->materials_used,
            'completed_on' => $g->completed_on?->toDateString(),
            'position' => (int) $g->sort_order,
            'created_at' => $g->created_at?->toIso8601String(),
        ];
    }

    /** Decode with GD, downscale to MAX_EDGE, flatten onto white and re-encode as JPEG (drops metadata). */
    private function render(UploadedFile $file): string
    {
        $real = (string) $file->getRealPath();
        $info = @getimagesize($real);
        $src = false;

        if ($info !== false) {
            $src = match ($info[2]) {
                IMAGETYPE_JPEG => @imagecreatefromjpeg($real),
                IMAGETYPE_PNG => @imagecreatefrompng($real),
                IMAGETYPE_WEBP => @imagecreatefromwebp($real),
                default => false,
            };
        }

        if (! $src) {
            throw ValidationException::withMessages(['image' => __('The image could not be processed.')]);
        }

        $w = imagesx($src);
        $h = imagesy($src);
        $scale = min(1, self::MAX_EDGE / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));

        $dst = imagecreatetruecolor($nw, $nh);
        imagefill($dst, 0, 0, (int) imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);

        ob_start();
        imagejpeg($dst, null, 85);

        return (string) ob_get_clean();
    }
}

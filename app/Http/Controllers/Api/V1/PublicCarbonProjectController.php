<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CarbonRegistryStatus;
use App\Enums\CompanyStatus;
use App\Enums\OrganisationType;
use App\Enums\ProductStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Public\CarbonProjectsController;
use App\Http\Resources\Api\V1\PublicCarbonProjectResource;
use App\Models\CarbonProject;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Public carbon endpoints, mirroring the web pages exactly: the directory
 * and detail show `active` listings of publicly-visible carbon-developer
 * companies (CarbonProjectsController); verify resolves only registered /
 * active registry projects (CarbonProjectVerificationController). The web
 * pages are NOT gated by `timber.signup.carbon_enabled` (the flag only
 * hides nav links and signup), so these are not gated either.
 */
class PublicCarbonProjectController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $types = array_values(array_intersect((array) $request->query('project_type', []), CarbonProjectsController::PROJECT_TYPES));

        return PublicCarbonProjectResource::collection(
            $this->visible()
                ->when($types !== [], fn (Builder $q) => $q->whereIn('project_type', $types))
                ->with('company:id,slug,legal_name,trade_name,region')
                ->orderByDesc('created_at')->orderByDesc('id')
                ->paginate(12),
        );
    }

    public function show(string $publicId): PublicCarbonProjectResource
    {
        return new PublicCarbonProjectResource(
            $this->visible()->where('public_id', $publicId)->with('company:id,slug,legal_name,trade_name,region')->firstOrFail(),
        );
    }

    public function verify(string $publicId): JsonResponse
    {
        $project = CarbonProject::query()
            ->where('public_id', $publicId)
            ->whereIn('registry_status', [CarbonRegistryStatus::Registered->value, CarbonRegistryStatus::Active->value])
            ->with('company:id,slug,legal_name,trade_name,status')
            ->firstOrFail();

        $company = $project->company;
        $verified = $company !== null && $company->status === CompanyStatus::Verified;

        return response()->json(['data' => [
            'public_id' => $project->public_id,
            'name' => $project->name,
            'project_type' => $project->project_type,
            'region' => $project->region,
            'area_hectares' => $project->area_hectares === null ? null : (string) $project->area_hectares,
            'registry_status' => ['value' => $project->registry_status->value, 'label' => $project->registry_status->label()],
            'boundary' => $project->boundary,
            'developer' => [
                'name' => $company?->legal_name ?? $company?->trade_name,
                'verified' => $verified,
                'slug' => $verified ? $company->slug : null,
            ],
            'verification_url' => route('carbon.verify', $project->public_id),
        ]]);
    }

    private function visible(): Builder
    {
        return CarbonProject::query()
            ->where('status', ProductStatus::Active->value)
            ->whereHas('company', fn (Builder $q) => $q
                ->publiclyVisible()
                ->where('type', OrganisationType::CarbonDeveloper->value));
    }
}

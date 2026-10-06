<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CarbonRegistryStatus;
use App\Enums\OrganisationType;
use App\Exceptions\Api\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CarbonProjectRequest;
use App\Http\Resources\Api\V1\CarbonProjectResource;
use App\Models\CarbonProject;
use App\Models\Company;
use App\Models\User;
use App\Services\SupplierApiScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * The caller's own carbon projects: API counterpart of the exporter
 * {@see \App\Filament\Exporter\Resources\CarbonProjects\CarbonProjectResource}.
 *
 * Access mirrors the resource's `currentCompanyIsCarbonDeveloper()`: the
 * caller's first company is a CarbonDeveloper, or the user holds the
 * `carbon_developer` role (403 otherwise). Like the web resource, ONLY
 * creation is gated by `timber.signup.carbon_enabled` (`carbon_disabled`
 * 403); existing projects stay listable/editable/deletable/submittable.
 * Edit/delete have no registry-status restriction in the Filament resource,
 * so none is applied here. Another company's project 404s.
 */
class CarbonProjectController extends Controller
{
    public function __construct(private readonly SupplierApiScope $scope) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorizeDeveloper($request->user());

        return CarbonProjectResource::collection(
            $this->projects($request->user())->orderByDesc('created_at')->orderByDesc('id')->paginate(15),
        );
    }

    public function store(CarbonProjectRequest $request): CarbonProjectResource
    {
        $user = $request->user();
        $this->authorizeDeveloper($user);

        if (! config('timber.signup.carbon_enabled', false)) {
            throw new ApiException(403, 'carbon_disabled', 'Carbon projects are not enabled on this platform yet.');
        }

        $company = $this->company($user);
        $project = CarbonProject::create([...$request->carbonData(), 'company_id' => $company->getKey()]);

        return new CarbonProjectResource($project->fresh());
    }

    public function show(Request $request, string $id): CarbonProjectResource
    {
        return new CarbonProjectResource($this->project($request->user(), $id));
    }

    public function update(CarbonProjectRequest $request, string $id): CarbonProjectResource
    {
        $project = $this->project($request->user(), $id);
        $project->update($request->carbonData());

        return new CarbonProjectResource($project->fresh());
    }

    public function destroy(Request $request, string $id): Response
    {
        $this->project($request->user(), $id)->delete();

        return response()->noContent();
    }

    /** Draft / rejected projects move to `submitted`; any other state is a 422. */
    public function submit(Request $request, string $id): CarbonProjectResource
    {
        $project = $this->project($request->user(), $id);
        $from = $project->registry_status ?? CarbonRegistryStatus::Draft;

        if (! $from->canTransitionTo(CarbonRegistryStatus::Submitted)) {
            throw new ApiException(422, 'invalid_registry_transition', "A project in '{$from->value}' status cannot be submitted for review.");
        }

        $project->transitionTo(CarbonRegistryStatus::Submitted);

        return new CarbonProjectResource($project->fresh());
    }

    private function authorizeDeveloper(User $user): void
    {
        $company = $user->companies()->first();

        $ok = ($company !== null && $company->type === OrganisationType::CarbonDeveloper)
            || $user->hasRole('carbon_developer');

        if (! $ok) {
            throw new ApiException(403, 'forbidden', 'This endpoint is for carbon developer accounts.');
        }
    }

    private function company(User $user): Company
    {
        $company = $this->scope->company($user);
        abort_if($company === null, 404);

        return $company;
    }

    private function projects(User $user): Builder
    {
        $this->authorizeDeveloper($user);

        return CarbonProject::query()->where('company_id', $this->company($user)->getKey());
    }

    private function project(User $user, string $id): CarbonProject
    {
        return $this->projects($user)->whereKey((int) $id)->firstOrFail();
    }
}

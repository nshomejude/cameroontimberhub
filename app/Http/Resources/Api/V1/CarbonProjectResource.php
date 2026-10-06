<?php

namespace App\Http\Resources\Api\V1;

use App\Enums\CarbonRegistryStatus;
use App\Models\CarbonProject;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A carbon project as its owning company sees it. The numeric id is the
 * company-scoped route key; verification_token is never exposed.
 *
 * @mixin CarbonProject
 */
class CarbonProjectResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'public_id' => $this->public_id,
            'name' => $this->name,
            'project_type' => $this->project_type,
            'status' => $this->status->value,
            'region' => $this->region,
            'area_hectares' => $this->area_hectares === null ? null : (string) $this->area_hectares,
            'estimated_credits_per_year' => $this->estimated_credits_per_year === null ? null : (string) $this->estimated_credits_per_year,
            'description' => $this->description,
            'boundary' => $this->boundary,
            'registry_status' => ['value' => $this->registry_status->value, 'label' => $this->registry_status->label()],
            'can_submit' => $this->registry_status->canTransitionTo(CarbonRegistryStatus::Submitted),
            'verification_url' => $this->registry_status->isPubliclyVerifiable() ? route('carbon.verify', $this->public_id) : null,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

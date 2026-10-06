<?php

namespace App\Http\Resources\Api\V1;

use App\Models\CarbonProject;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public view of an active carbon project: keyed by public_id only; no
 * numeric id, verification token or owner contact details.
 *
 * @mixin CarbonProject
 */
class PublicCarbonProjectResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $company = $this->company;

        return [
            'public_id' => $this->public_id,
            'name' => $this->name,
            'project_type' => $this->project_type,
            'region' => $this->region,
            'area_hectares' => $this->area_hectares === null ? null : (string) $this->area_hectares,
            'estimated_credits_per_year' => $this->estimated_credits_per_year === null ? null : (string) $this->estimated_credits_per_year,
            'description' => $this->description,
            'boundary' => $this->boundary,
            'registry_status' => ['value' => $this->registry_status->value, 'label' => $this->registry_status->label()],
            'verification_url' => $this->registry_status->isPubliclyVerifiable() ? route('carbon.verify', $this->public_id) : null,
            'developer' => $company === null ? null : [
                'slug' => $company->slug,
                'name' => $company->legal_name ?? $company->trade_name,
                'region' => $company->region,
            ],
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}

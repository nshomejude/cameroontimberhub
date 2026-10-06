<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\ProductStatus;
use App\Support\GeoJsonPolygon;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Mirrors the exporter CarbonProjectForm: name + project_type + status
 * (listing visibility) required; region, area_hectares, estimated credits
 * (>= 0), description and a GeoJSON Polygon boundary optional. PATCH is
 * partial (`sometimes`).
 */
class CarbonProjectRequest extends FormRequest
{
    public const PROJECT_TYPES = ['reforestation', 'afforestation', 'avoided_deforestation', 'agroforestry'];

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $req = $this->isMethod('PATCH') ? ['sometimes', 'required'] : ['required'];

        return [
            'name' => [...$req, 'string', 'max:200'],
            'project_type' => [...$req, Rule::in(self::PROJECT_TYPES)],
            'status' => [...$req, Rule::in(array_map(fn (ProductStatus $s) => $s->value, ProductStatus::cases()))],
            'region' => ['nullable', 'string', 'max:150'],
            'area_hectares' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'estimated_credits_per_year' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'description' => ['nullable', 'string', 'max:20000'],
            'boundary' => ['nullable', static function (string $attribute, mixed $value, Closure $fail): void {
                if ($value === null || $value === '') {
                    return;
                }
                $decoded = is_array($value) ? $value : json_decode((string) $value, true);
                if (! is_array($decoded) || ! GeoJsonPolygon::isValid($decoded)) {
                    $fail('The project boundary must be a valid GeoJSON Polygon.');
                }
            }],
        ];
    }

    /** @return array<string, mixed> */
    public function carbonData(): array
    {
        $data = $this->validated();

        if (array_key_exists('boundary', $data) && $data['boundary'] === '') {
            $data['boundary'] = null;
        }

        return $data;
    }
}

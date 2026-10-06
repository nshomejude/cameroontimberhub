<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Middleware\SetLocale;
use App\Support\Geo\CountryCodes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];
        if (is_string($this->input('country'))) {
            $merge['country'] = strtoupper(trim($this->input('country')));
        }
        if (is_string($this->input('bio'))) {
            $merge['bio'] = trim(strip_tags($this->input('bio')));
        }
        $this->merge($merge);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:32'],
            // Reuses SetLocale::SUPPORTED — the same list the middleware
            // already accepts from the session/header — so there is exactly
            // one place the supported-locale list is defined.
            'locale' => ['sometimes', 'nullable', Rule::in(SetLocale::SUPPORTED)],
            'job_title' => ['sometimes', 'nullable', 'string', 'max:100'],
            'country' => ['sometimes', 'nullable', 'string', Rule::in(CountryCodes::all())],
            'timezone' => ['sometimes', 'nullable', 'string', Rule::in(timezone_identifiers_list())],
            'bio' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }
}

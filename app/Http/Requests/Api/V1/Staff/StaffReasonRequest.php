<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Staff;

use Illuminate\Foundation\Http\FormRequest;

/** A mandatory free-text reason (reject / return / suspend / needs-correction ...). */
class StaffReasonRequest extends FormRequest
{
    public const MIN = 10;

    public const MAX = 500;

    public function authorize(): bool
    {
        // Authorization is enforced by the route middleware (api.staff) and
        // the per-action permission check in the controller.
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:'.self::MIN, 'max:'.self::MAX],
        ];
    }
}

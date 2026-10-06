<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Staff;

use Illuminate\Foundation\Http\FormRequest;

class StaffApproveDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            // Required by VerificationService for permit/certificate types
            // (documentType.requires_expiry) when the document has none yet.
            'expiry_date' => ['nullable', 'date', 'after:today'],
        ];
    }
}

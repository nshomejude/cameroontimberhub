<?php

namespace App\Http\Resources\Api\V1;

use App\Models\CompanyDocument;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One public certification row. Expects the controller's joined attributes
 * `type_key`, `type_name` and `company_slug`.
 *
 * Mapping notes (nothing invented):
 * - `issuer` / `certificate_number` come only from the document's structured
 *   `sigif_fields` JSON (keys `issuer`, `certificate_number`); null otherwise.
 * - The platform has NO revoked/suspended document state, so `status` is only
 *   valid | expiring | expired (30-day window, same as
 *   HasDocuments::documentComplianceState()).
 * - A combined FSC / PEFC type is NOT guessed: type `other`, label "FSC / PEFC".
 * - `file_url` is always null: documents live on a private disk with no public
 *   signed-URL route.
 * - `verify_url` is the public company page (no per-document verify route).
 *
 * @mixin CompanyDocument
 */
class SupplierCertificationResource extends JsonResource
{
    public const EXPIRING_WINDOW_DAYS = 30;

    /** document_types.key => [api type, label] */
    private const TYPES = [
        'cites_permit' => ['cites', 'CITES permit'],
        'legality_certificate' => ['legality', 'Legality certificate'],
        'quality_certificate' => ['other', 'Quality certificate'],
        'fsc' => ['fsc', 'FSC certificate'],
        'pefc' => ['pefc', 'PEFC certificate'],
        'fsc_pefc' => ['other', 'FSC / PEFC'],
        'flegt' => ['flegt', 'FLEGT licence'],
        'flegt_license' => ['flegt', 'FLEGT licence'],
        'iso' => ['iso', 'ISO certificate'],
        'iso_certificate' => ['iso', 'ISO certificate'],
    ];

    /** @return list<string> */
    public static function certificationKeys(): array
    {
        return array_keys(self::TYPES);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        [$type, $label] = self::TYPES[$this->type_key] ?? ['other', (string) $this->type_name];

        return [
            'id' => $this->id,
            'type' => $type,
            'type_label' => $label,
            'issuer' => $this->field('issuer'),
            'certificate_number' => $this->field('certificate_number'),
            'valid_from' => $this->issue_date?->toDateString(),
            'valid_until' => $this->expiry_date?->toDateString(),
            'status' => $this->certStatus(),
            'verify_url' => route('companies.show', ['slug' => $this->company_slug]),
            'file_url' => null,
        ];
    }

    private function field(string $key): ?string
    {
        $value = data_get($this->sigif_fields, $key);

        return is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }

    private function certStatus(): string
    {
        if ($this->expiry_date === null) {
            return 'valid';
        }
        if ($this->expiry_date->lt(today())) {
            return 'expired';
        }

        return $this->expiry_date->lte(today()->addDays(self::EXPIRING_WINDOW_DAYS)) ? 'expiring' : 'valid';
    }
}

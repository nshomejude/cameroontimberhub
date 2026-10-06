<?php

declare(strict_types=1);

namespace App\Services;

use App\Actions\Company\RequestCompanySuspension;
use App\Domain\Catalog\Commands\PublishProductCommand;
use App\Enums\CompanyStatus;
use App\Enums\ProductStatus;
use App\Enums\ReportableKind;
use App\Enums\ReportStatus;
use App\Models\Company;
use App\Models\CompanySuspensionRequest;
use App\Models\ContentReport;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Product;
use App\Models\User;
use App\Notifications\ModerationWarningNotification;
use App\Support\Bus\CommandBus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The single implementation of every staff decision on a user report; called by
 * both the Filament ContentReport resource and the staff mobile API.
 *
 * Each decision runs in one transaction that re-reads the report under a row
 * lock, so only an OPEN report can be acted on and two staff members racing
 * cannot both succeed. Illegal states (already handled, target gone, wrong
 * kind...) throw RuntimeException; the API maps that to 422 `invalid_transition`
 * and Filament to a notification.
 */
class ContentReportModerationService
{
    public const RESOLUTION_DISMISSED = 'dismissed';

    public const RESOLUTION_LISTING_UNPUBLISHED = 'listing_unpublished';

    public const RESOLUTION_SUSPENSION_REQUESTED = 'suspension_requested';

    public const RESOLUTION_USER_WARNED = 'user_warned';

    public const RESOLUTION_OTHER = 'other';

    /** API `resolution` input => internal resolution stored on the report. */
    public const ACTION_MAP = [
        'unpublish_listing' => self::RESOLUTION_LISTING_UNPUBLISHED,
        'request_suspension' => self::RESOLUTION_SUSPENSION_REQUESTED,
        'warn_user' => self::RESOLUTION_USER_WARNED,
        'other' => self::RESOLUTION_OTHER,
    ];

    public function __construct(private readonly CommandBus $bus) {}

    public function dismiss(ContentReport $report, User $staff, ?string $note = null): ContentReport
    {
        return $this->resolve($report, $staff, ReportStatus::Dismissed, self::RESOLUTION_DISMISSED, $note);
    }

    /** @param string $action one of the keys of ACTION_MAP */
    public function act(ContentReport $report, User $staff, string $action, ?string $note = null): ContentReport
    {
        return match ($action) {
            'unpublish_listing' => $this->unpublishListing($report, $staff, $note),
            'request_suspension' => $this->requestSuspension($report, $staff, $note),
            'warn_user' => $this->warnUser($report, $staff, (string) $note),
            'other' => $this->markActioned($report, $staff, (string) $note),
            default => throw new RuntimeException("Unknown report action [{$action}]."),
        };
    }

    public function unpublishListing(ContentReport $report, User $staff, ?string $note = null): ContentReport
    {
        return $this->resolve($report, $staff, ReportStatus::Actioned, self::RESOLUTION_LISTING_UNPUBLISHED, $note, function (ContentReport $r): array {
            if ($r->reportable_type !== ReportableKind::Product) {
                throw new RuntimeException('Only a reported listing can be unpublished.');
            }

            $product = Product::query()->find($r->reportable_id);
            if (! $product) {
                throw new RuntimeException('The reported listing no longer exists.');
            }
            if ($product->status !== ProductStatus::Active) {
                throw new RuntimeException("Cannot unpublish a product that is {$product->status->value}.");
            }

            // Same seam as the moderation flow: ProductObserver side-effects fire.
            $this->bus->dispatch(new PublishProductCommand(['status' => ProductStatus::Draft->value], $product->getKey()));

            return ['product_id' => $product->getKey()];
        });
    }

    public function requestSuspension(ContentReport $report, User $staff, ?string $note = null): ContentReport
    {
        return $this->resolve($report, $staff, ReportStatus::Actioned, self::RESOLUTION_SUSPENSION_REQUESTED, $note, function (ContentReport $r) use ($staff, $note): array {
            $company = $this->companyFor($r);
            if (! $company) {
                throw new RuntimeException('No company could be determined for this report.');
            }
            if ($company->status !== CompanyStatus::Verified) {
                throw new RuntimeException("Only a verified company can be suspended (this one is {$company->status->value}).");
            }
            if (CompanySuspensionRequest::query()->where('company_id', $company->getKey())->where('status', 'pending')->exists()) {
                throw new RuntimeException('A suspension request for this company is already awaiting approval.');
            }

            $reason = 'User report #'.$r->getKey().' ('.$r->reason->value.')'.(filled($note) ? ': '.$note : '');
            $request = app(RequestCompanySuspension::class)->execute($company, $reason, $staff);

            return ['company_id' => $company->getKey(), 'suspension_request_id' => $request->getKey()];
        });
    }

    public function warnUser(ContentReport $report, User $staff, string $note): ContentReport
    {
        return $this->resolve($report, $staff, ReportStatus::Actioned, self::RESOLUTION_USER_WARNED, $note, function (ContentReport $r) use ($note): array {
            $user = $r->reported_user_id ? User::query()->find($r->reported_user_id) : null;
            if (! $user) {
                throw new RuntimeException('The reported user no longer exists.');
            }

            $user->notify(new ModerationWarningNotification($note));

            return ['warned_user_id' => $user->getKey()];
        });
    }

    public function markActioned(ContentReport $report, User $staff, string $note): ContentReport
    {
        return $this->resolve($report, $staff, ReportStatus::Actioned, self::RESOLUTION_OTHER, $note);
    }

    /**
     * Content the report points at: the live record when it still exists, else
     * the snapshot captured at report time. Every value is a plain string —
     * escape at render time.
     *
     * @return array{source: string, kind: string, fields: array<string, string>}
     */
    public function content(ContentReport $report): array
    {
        $kind = $report->reportable_type;
        $live = $report->reportable();

        if ($live) {
            return ['source' => 'live', 'kind' => $kind->value, 'fields' => $this->liveFields($live)];
        }

        $snapshot = $report->getAttribute('snapshot');
        if (is_string($snapshot)) {
            $snapshot = json_decode($snapshot, true);
        }

        if (is_array($snapshot) && $snapshot !== []) {
            $fields = [];
            foreach ($snapshot as $key => $value) {
                $fields[(string) $key] = Str::limit(is_scalar($value) || $value === null ? (string) $value : (string) json_encode($value), 2000);
            }

            return ['source' => 'snapshot', 'kind' => $kind->value, 'fields' => $fields];
        }

        return ['source' => 'unavailable', 'kind' => $kind->value, 'fields' => []];
    }

    /** Other OPEN reports against the same user (excluding $report itself). */
    public function otherOpenReportsAboutUser(ContentReport $report): int
    {
        if (! $report->reported_user_id) {
            return 0;
        }

        return ContentReport::query()
            ->where('reported_user_id', $report->reported_user_id)
            ->where('status', ReportStatus::Open->value)
            ->whereKeyNot($report->getKey())
            ->count();
    }

    /* ------------------------------------------------------------ internals */

    /** @param ?\Closure(ContentReport): array<string, mixed> $effect */
    private function resolve(ContentReport $report, User $staff, ReportStatus $status, string $resolution, ?string $note, ?\Closure $effect = null): ContentReport
    {
        return DB::transaction(function () use ($report, $staff, $status, $resolution, $note, $effect): ContentReport {
            $fresh = ContentReport::query()->whereKey($report->getKey())->lockForUpdate()->firstOrFail();

            if (! $fresh->isOpen()) {
                throw new RuntimeException("This report has already been handled ({$fresh->status->value}).");
            }

            $effects = $effect ? $effect($fresh) : [];

            $fresh->forceFill([
                'status' => $status,
                'reviewed_by' => $staff->getKey(),
                'reviewed_at' => now(),
                'resolution' => $resolution,
                'resolution_note' => filled($note) ? $note : null,
            ])->save();

            activity('moderation')->performedOn($fresh)->causedBy($staff)
                ->event('report_'.$resolution)
                ->withProperties(['resolution' => $resolution, 'status' => $status->value, 'note' => $note] + $effects)
                ->log('User report handled by staff: '.$resolution);

            return $fresh;
        });
    }

    private function companyFor(ContentReport $report): ?Company
    {
        $live = $report->reportable();

        $company = match (true) {
            $live instanceof Company => $live,
            $live instanceof Product => $live->company,
            $live instanceof Message => $live->sender_company_id ? Company::query()->find($live->sender_company_id) : null,
            $live instanceof Conversation => $live->company,
            default => null,
        };

        if ($company) {
            return $company;
        }

        $userId = $live instanceof User ? $live->getKey() : $report->reported_user_id;

        return $userId ? User::query()->find($userId)?->companies()->orderBy('companies.id')->first() : null;
    }

    /** @return array<string, string> */
    private function liveFields(Model $live): array
    {
        return match (true) {
            $live instanceof Message => [
                'body' => Str::limit(trim((string) $live->body), 2000),
                'sender' => (string) ($live->sender?->name ?? '—'),
                'sent_at' => (string) $live->created_at?->toDateTimeString(),
                'conversation_id' => (string) $live->conversation_id,
            ],
            $live instanceof Product => [
                'name' => (string) $live->name,
                'company' => (string) ($live->company?->legal_name ?? '—'),
                'status' => $live->status->value,
            ],
            $live instanceof Company => [
                'name' => (string) $live->legal_name,
                'status' => $live->status->value,
            ],
            $live instanceof User => [
                'name' => (string) $live->name,
            ],
            $live instanceof Conversation => [
                'subject' => $live->subjectLine(),
                'conversation_id' => (string) $live->getKey(),
            ],
            default => [],
        };
    }
}

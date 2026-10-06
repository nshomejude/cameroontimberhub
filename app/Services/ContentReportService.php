<?php

namespace App\Services;

use App\Enums\ReportableKind;
use App\Enums\ReportReason;
use App\Enums\ReportStatus;
use App\Exceptions\Api\ApiException;
use App\Models\Company;
use App\Models\ContentReport;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Product;
use App\Models\User;
use App\Notifications\ContentReportedStaffNotification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Users reporting messages, listings, companies, users and conversations.
 *
 * Callers return 201 when the returned report `wasRecentlyCreated`, else 200
 * (the reporter already had an OPEN report on that target).
 */
class ContentReportService
{
    public const NOTE_MAX = 1000;
    public const STAFF_PERMISSION = 'inquiries.review';
    public const MAX_STAFF_RECIPIENTS = 20;

    /**
     * @throws ApiException `report_target_not_found` (404) or `cannot_report_self` (422)
     * @throws ValidationException when the note is too long
     */
    public function report(User $reporter, ReportableKind $kind, int $id, ReportReason $reason, ?string $note = null): ContentReport
    {
        $note = $this->cleanNote($note);
        [$target, $reportedUserId] = $this->resolve($reporter, $kind, $id);

        $existing = $this->openReport($reporter, $kind, $id);
        if ($existing) {
            return $existing;
        }

        try {
            $report = ContentReport::create([
                'reporter_id' => $reporter->getKey(),
                'reportable_type' => $kind,
                'reportable_id' => $id,
                'reported_user_id' => $reportedUserId,
                'reason' => $reason,
                'note' => $note,
                'status' => ReportStatus::Open,
                'snapshot' => $this->snapshot($kind, $target),
            ]);
        } catch (UniqueConstraintViolationException) {
            // Lost a race with a concurrent identical report: idempotent.
            return $this->openReport($reporter, $kind, $id) ?? throw $this->notFound();
        }

        $this->notifyStaff($report, $reporter);

        return $report;
    }

    public function canReport(User $reporter, ReportableKind $kind, int $id): bool
    {
        try {
            $this->resolve($reporter, $kind, $id);

            return true;
        } catch (ApiException) {
            return false;
        }
    }

    private function openReport(User $reporter, ReportableKind $kind, int $id): ?ContentReport
    {
        return ContentReport::query()
            ->where('reporter_id', $reporter->getKey())
            ->where('reportable_type', $kind->value)
            ->where('reportable_id', $id)
            ->where('status', ReportStatus::Open->value)
            ->first();
    }

    private function cleanNote(?string $note): ?string
    {
        if ($note === null) {
            return null;
        }

        $note = trim(strip_tags($note));
        if ($note === '') {
            return null;
        }

        if (mb_strlen($note) > self::NOTE_MAX) {
            throw ValidationException::withMessages(['note' => [__('safety.errors.note_too_long')]]);
        }

        return $note;
    }

    /**
     * @return array{0: Model, 1: int|null} the target and the account responsible for it
     */
    private function resolve(User $reporter, ReportableKind $kind, int $id): array
    {
        return match ($kind) {
            ReportableKind::Message => $this->resolveMessage($reporter, $id),
            ReportableKind::Conversation => $this->resolveConversation($reporter, $id),
            ReportableKind::Product => $this->resolveProduct($reporter, $id),
            ReportableKind::Company => $this->resolveCompany($reporter, $id),
            ReportableKind::User => $this->resolveUser($reporter, $id),
        };
    }

    private function resolveMessage(User $reporter, int $id): array
    {
        $message = Message::query()->with('conversation')->find($id);
        if (! $message || ! $message->conversation || ! $message->conversation->includes($reporter)) {
            throw $this->notFound();
        }

        if ($message->sender_user_id !== null && (int) $message->sender_user_id === (int) $reporter->getKey()) {
            throw $this->self();
        }

        return [$message, $message->sender_user_id ? (int) $message->sender_user_id : null];
    }

    private function resolveConversation(User $reporter, int $id): array
    {
        $conversation = Conversation::query()->find($id);
        if (! $conversation || ! $conversation->includes($reporter)) {
            throw $this->notFound();
        }

        $other = (int) $conversation->user_id === (int) $reporter->getKey()
            ? $this->companyOwnerId($conversation->company_id)
            : (int) $conversation->user_id;

        return [$conversation, $other];
    }

    private function resolveProduct(User $reporter, int $id): array
    {
        $product = Product::query()->with('company')->find($id);
        if (! $product || ! $product->company) {
            throw $this->notFound();
        }

        if ($this->belongsToCompany($reporter, $product->company_id)) {
            throw $this->self();
        }

        if ($product->status !== \App\Enums\ProductStatus::Active || ! $product->company->isPubliclyVisible()) {
            throw $this->notFound();
        }

        return [$product, $this->companyOwnerId($product->company_id)];
    }

    private function resolveCompany(User $reporter, int $id): array
    {
        $company = Company::query()->find($id);
        if (! $company) {
            throw $this->notFound();
        }

        if ($this->belongsToCompany($reporter, $company->getKey())) {
            throw $this->self();
        }

        if (! $company->isPubliclyVisible()) {
            throw $this->notFound();
        }

        return [$company, $this->companyOwnerId($company->getKey())];
    }

    private function resolveUser(User $reporter, int $id): array
    {
        if ($id === (int) $reporter->getKey()) {
            throw $this->self();
        }

        $user = User::query()->find($id);
        if (! $user) {
            throw $this->notFound();
        }

        $sharesConversation = Conversation::query()
            ->where(function ($q) use ($reporter, $user) {
                $q->where('user_id', $reporter->getKey())->whereHas('company.users', fn ($u) => $u->whereKey($user->getKey()));
            })
            ->orWhere(function ($q) use ($reporter, $user) {
                $q->where('user_id', $user->getKey())->whereHas('company.users', fn ($u) => $u->whereKey($reporter->getKey()));
            })
            ->exists();

        $inVisibleCompany = $sharesConversation || $user->companies()
            ->get()
            ->contains(fn (Company $c) => $c->isPubliclyVisible());

        if (! $inVisibleCompany) {
            throw $this->notFound();
        }

        return [$user, (int) $user->getKey()];
    }

    private function belongsToCompany(User $user, int $companyId): bool
    {
        return $user->companies()->whereKey($companyId)->exists();
    }

    /** The company's owner (falling back to the primary, then any, member). */
    private function companyOwnerId(?int $companyId): ?int
    {
        if (! $companyId) {
            return null;
        }

        $id = Company::query()->find($companyId)?->users()
            ->orderByRaw("CASE WHEN company_user.role = 'owner' THEN 0 ELSE 1 END")
            ->orderByDesc('company_user.is_primary')
            ->orderBy('users.id')
            ->value('users.id');

        return $id ? (int) $id : null;
    }

    /** @return array<string, mixed> */
    private function snapshot(ReportableKind $kind, Model $target): array
    {
        return match ($kind) {
            ReportableKind::Message => [
                'body' => $target->body,
                'type' => $target->type?->value,
                'sender_user_id' => $target->sender_user_id,
                'sender_name' => $target->sender?->name,
                'conversation_id' => $target->conversation_id,
                'created_at' => $target->created_at?->toIso8601String(),
            ],
            ReportableKind::Product => [
                'name' => $target->name,
                'slug' => $target->slug,
                'company_id' => $target->company_id,
                'company_name' => $target->company?->name,
            ],
            ReportableKind::Company => [
                'name' => $target->name,
                'slug' => $target->slug,
            ],
            ReportableKind::User => [
                'name' => $target->name,
                'email' => $this->maskEmail((string) $target->email),
            ],
            ReportableKind::Conversation => [
                'subject' => $target->subject,
                'buyer' => ['id' => $target->user_id, 'name' => $target->user?->name],
                'company' => ['id' => $target->company_id, 'name' => $target->company?->name],
                'last_messages' => $target->messages()
                    ->latest('id')->limit(5)->pluck('body')
                    ->reverse()->values()->all(),
            ],
        };
    }

    private function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return Str::substr($local, 0, 1).'***'.($domain !== '' ? '@'.$domain : '');
    }

    /** A failure to notify must never fail the user's report. */
    private function notifyStaff(ContentReport $report, User $reporter): void
    {
        try {
            $staff = User::query()
                ->permission(self::STAFF_PERMISSION)
                ->whereKeyNot($reporter->getKey())
                ->orderBy('users.id')
                ->limit(self::MAX_STAFF_RECIPIENTS)
                ->get();

            if ($staff->isNotEmpty()) {
                Notification::send($staff, new ContentReportedStaffNotification($report));
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function notFound(): ApiException
    {
        return new ApiException(404, 'report_target_not_found', __('safety.errors.report_target_not_found'));
    }

    private function self(): ApiException
    {
        return new ApiException(422, 'cannot_report_self', __('safety.errors.cannot_report_self'));
    }
}

<?php

namespace App\Notifications;

use App\Models\ContentReport;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * Tells staff holding `inquiries.review` that a user reported content. Staff
 * alerts are operational, so they are not preference-gated. The reporter is
 * never notified of outcomes.
 */
class ContentReportedStaffNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public const TYPE = 'content_reported_staff';

    public function __construct(public ContentReport $report) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $kind = $this->report->reportable_type->value;
        $reason = __('safety.reasons.'.$this->report->reason->value);

        $rows = [
            __('safety.report_staff.kind') => ucfirst($kind),
            __('safety.report_staff.reason') => $reason,
        ];
        if (filled($this->report->note)) {
            $rows[__('safety.report_staff.note')] = $this->report->note;
        }

        return (new MailMessage)
            ->subject(__('safety.report_staff.subject', ['kind' => $kind, 'reason' => $reason]))
            ->markdown('emails.content-reported-staff', [
                'heading' => __('safety.report_staff.heading', ['kind' => $kind]),
                'why' => __('safety.report_staff.why'),
                'rows' => $rows,
                'action' => __('safety.report_staff.action'),
                'url' => $this->url(),
            ]);
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $kind = $this->report->reportable_type->value;

        return [
            'type' => self::TYPE,
            'title' => __('safety.report_staff.title'),
            'body' => __('safety.report_staff.subject', [
                'kind' => $kind,
                'reason' => __('safety.reasons.'.$this->report->reason->value),
            ]),
            'report_id' => $this->report->getKey(),
            'reportable_type' => $kind,
            'reason' => $this->report->reason->value,
            'url' => $this->url(),
        ];
    }

    private function url(): string
    {
        $name = 'filament.admin.resources.content-reports.view';

        return Route::has($name)
            ? route($name, ['record' => $this->report->getKey()])
            : url('/admin');
    }

    public function failed(Throwable $e): void
    {
        Log::error('Content report staff notification failed', [
            'report_id' => $this->report->getKey(),
            'error' => $e->getMessage(),
        ]);
    }
}

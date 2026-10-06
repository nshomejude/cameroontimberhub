<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;

/**
 * Standard, neutral warning sent to a user after staff reviewed a report about
 * their content. Deliberately says nothing about who reported them. Always mail
 * + in-app: a conduct warning must not be silently muted by preferences.
 */
class ModerationWarningNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public const TYPE = 'moderation_warning';

    public function __construct(public string $staffNote = '') {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(__('notifications.moderation_warning.subject'))
            ->line(__('notifications.moderation_warning.line'));

        if (filled($this->staffNote)) {
            $mail->line(__('notifications.moderation_warning.note', ['note' => $this->staffNote]));
        }

        return $mail->line(__('notifications.moderation_warning.footer'));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => self::TYPE,
            'title' => __('notifications.moderation_warning.subject'),
            'body' => __('notifications.moderation_warning.line'),
            'note' => $this->staffNote,
        ];
    }

    public function failed(?\Throwable $e): void
    {
        Log::channel('errors')->error('ModerationWarningNotification failed permanently — warning was not delivered.', [
            'notification' => self::class,
            'exception' => $e?->getMessage(),
            'exception_class' => $e ? $e::class : null,
        ]);
    }
}

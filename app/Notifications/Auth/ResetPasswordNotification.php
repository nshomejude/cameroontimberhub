<?php

namespace App\Notifications\Auth;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;

/**
 * SECURITY-layout password reset link. Used by both the web and API forgot
 * password flows (they share the default broker); the link always opens the
 * web `password.reset` page.
 */
class ResetPasswordNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $token) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = route('password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ]);

        $minutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);

        return (new MailMessage)
            ->subject(__('Reset your Cameroon Timber Hub password'))
            ->markdown('emails.auth.reset-password', [
                'url' => $url,
                'expires' => trans_choice('{1} :count minute|[2,*] :count minutes', $minutes, ['count' => $minutes]),
            ]);
    }

    public function failed(?\Throwable $e): void
    {
        Log::channel('errors')->error('ResetPasswordNotification failed permanently — reset email was not sent.', [
            'notification' => self::class,
            'exception' => $e?->getMessage(),
            'exception_class' => $e ? $e::class : null,
        ]);
    }
}

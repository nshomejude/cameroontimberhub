<?php

namespace App\Notifications\Auth;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Log;

/**
 * SECURITY-layout email verification link, queued so an SMTP failure can
 * never 500 a registration after the user row already exists.
 */
class QueuedVerifyEmail extends VerifyEmail implements ShouldQueue
{
    use Queueable;

    public function toMail($notifiable): MailMessage
    {
        $minutes = (int) config('auth.verification.expire', 60);

        return (new MailMessage)
            ->subject(__('Confirm your Cameroon Timber Hub email address'))
            ->markdown('emails.auth.verify-email', [
                'url' => $this->verificationUrl($notifiable),
                'expires' => trans_choice('{1} :count minute|[2,*] :count minutes', $minutes, ['count' => $minutes]),
            ]);
    }

    public function failed(?\Throwable $e): void
    {
        Log::channel('errors')->error('QueuedVerifyEmail failed permanently — verification email was not sent.', [
            'notification' => self::class,
            'exception' => $e?->getMessage(),
            'exception_class' => $e ? $e::class : null,
        ]);
    }
}

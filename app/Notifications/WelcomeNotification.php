<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;

/**
 * LETTER-layout welcome sent once after registration (web and API). Content
 * varies by account type: pure-demand roles (buyer, carbon_buyer) get buyer
 * steps; every company-forming role gets supplier-style onboarding steps.
 */
class WelcomeNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $accountType = 'buyer') {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $buyer = in_array($this->accountType, ['buyer', 'carbon_buyer'], true);

        if ($buyer) {
            $intro = __('Thank you for joining Cameroon Timber Hub. You can now source verified timber directly from Cameroonian suppliers and trade with confidence.');
            $steps = [
                [__('Post a request for quotation'), __('Describe the species, grade and volume you need.')],
                [__('Compare verified suppliers'), __('Review quotes and each supplier\'s verification record.')],
                [__('Order with confidence'), __('Track your order and shipment from your account.')],
            ];
            $cta = __('Go to my account');
            $url = route('account.index');
        } else {
            $intro = __('Thank you for joining Cameroon Timber Hub. Your company profile is the first thing buyers look at, so completing it is the best way to start.');
            $steps = [
                [__('Complete your company profile'), __('Add your legal details, location and contact information.')],
                [__('Submit documents for verification'), __('Verified suppliers earn the trust badge buyers look for.')],
                [__('List your products'), __('Publish species, grades and volumes so buyers can find you.')],
            ];
            $cta = __('Open my dashboard');
            $url = url('/dashboard');
        }

        return (new MailMessage)
            ->subject(__('Welcome to Cameroon Timber Hub'))
            ->markdown('emails.auth.welcome', [
                'name' => $notifiable->name,
                'intro' => $intro,
                'steps' => $steps,
                'cta' => $cta,
                'url' => $url,
            ]);
    }

    public function failed(?\Throwable $e): void
    {
        Log::channel('errors')->error('WelcomeNotification failed permanently — welcome email was not sent.', [
            'notification' => self::class,
            'exception' => $e?->getMessage(),
            'exception_class' => $e ? $e::class : null,
        ]);
    }
}

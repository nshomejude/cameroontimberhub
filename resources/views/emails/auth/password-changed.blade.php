<x-mail::message layout="security" :subject="__('Your password was changed')" :preheader="__('Your Cameroon Timber Hub password was just changed.')" :notYou="__('If you did not change your password, reset it now and contact :email immediately.', ['email' => App\Support\Mail\MailLinks::SUPPORT])" :reason="__('This is a security notice about your Cameroon Timber Hub account.')">
{{ __('The password for your account was changed.') }}

<x-mail::facts :rows="[__('Account') => $email, __('When') => $when]" />

<x-mail::button :url="$resetUrl">
{{ __('Secure my account') }}
</x-mail::button>
</x-mail::message>

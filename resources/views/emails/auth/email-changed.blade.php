<x-mail::message layout="security" :subject="__('Your email address was changed')" :preheader="__('The email address on your Cameroon Timber Hub account was changed.')" :notYou="__('If you did not make this change, reset your password now and contact :email immediately.', ['email' => App\Support\Mail\MailLinks::SUPPORT])" :reason="__('This is a security notice about your Cameroon Timber Hub account.')">
{{ __('The email address on your account was changed. This address no longer signs in to the account.') }}

<x-mail::facts :rows="[__('New email') => $newEmail, __('When') => $when]" />

<x-mail::button :url="$resetUrl">
{{ __('Secure my account') }}
</x-mail::button>
</x-mail::message>

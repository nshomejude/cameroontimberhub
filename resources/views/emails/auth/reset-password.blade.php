<x-mail::message layout="security" :subject="__('Reset your password')" :expires="$expires" :preheader="__('Use this link to choose a new password.')" :reason="__('You are receiving this email because a password reset was requested for your Cameroon Timber Hub account.')">
{{ __('We received a request to reset the password for your account. Choose a new password using the button below.') }}

<x-mail::button :url="$url">
{{ __('Reset password') }}
</x-mail::button>

<x-mail::subcopy>
{{ __('If the button does not work, copy this link into your browser:') }} {{ $url }}
</x-mail::subcopy>
</x-mail::message>

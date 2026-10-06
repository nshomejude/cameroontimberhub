<x-mail::message layout="security" :subject="__('Confirm your email address')" :expires="$expires" :preheader="__('One tap confirms your email and opens your account.')" :reason="__('You are receiving this email because this address was used to create a Cameroon Timber Hub account.')">
{{ __('Thank you for joining Cameroon Timber Hub. Please confirm that this is your email address so you can request quotes, receive offers and keep your account secure.') }}

<x-mail::button :url="$url">
{{ __('Confirm my email') }}
</x-mail::button>

<x-mail::subcopy>
{{ __('If the button does not work, copy this link into your browser:') }} {{ $url }}
</x-mail::subcopy>
</x-mail::message>

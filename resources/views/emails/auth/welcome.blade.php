<x-mail::message layout="letter" :subject="__('Welcome to Cameroon Timber Hub')" :name="$name" :preheader="__('Your account is ready. Here are your first three steps.')" :reason="__('You are receiving this email because an account was created with this address on Cameroon Timber Hub.')">
{{ $intro }}

{{ __('Your first three steps:') }}

<x-mail::steps :items="$steps" />

<x-mail::button :url="$url">
{{ $cta }}
</x-mail::button>

{{ __('If you need a hand at any point, just reply to this email.') }}
</x-mail::message>

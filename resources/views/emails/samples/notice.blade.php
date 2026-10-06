<x-mail::message layout="notice" :subject="$subject" :preheader="__('A sample activity notice.')" :reason="__('You are receiving this email because you follow this request on Cameroon Timber Hub.')">
{{ __('A supplier has responded to your request.') }}

<x-mail::facts :rows="$rows" />

<x-mail::callout :title="__('Good to know')">
{{ $note }}
</x-mail::callout>

<x-mail::button :url="$url">
{{ __('View the quote') }}
</x-mail::button>

<x-mail::link :url="$url">
{{ __('Or open it in your browser') }}
</x-mail::link>

<x-mail::divider />
</x-mail::message>

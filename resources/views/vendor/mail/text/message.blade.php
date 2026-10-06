@props([
    'layout' => 'notice',
    'subject' => null,
    'name' => null,
    'reason' => null,
    'preheader' => null,
    'settings' => null,
    'expires' => null,
    'notYou' => null,
])
@php
    $layout = in_array($layout, ['letter', 'notice', 'security'], true) ? $layout : 'notice';
    $showSettings = $settings ?? ($layout !== 'security');
@endphp
<x-mail::layout>
<x-slot:header>
<x-mail::header :url="config('app.url')" :badge="$layout === 'security' ? __('Account security') : null" />
</x-slot:header>
<x-slot:intro>
@if ($subject)
{{ $subject }}
{{ str_repeat('-', 24) }}

@endif
@if ($layout === 'letter')
{{ now()->translatedFormat('j F Y') }}

{{ __('Dear :name,', ['name' => $name ?: __('valued member')]) }}

@endif
@if ($layout === 'security' && $expires)
{{ __('This link expires in :time.', ['time' => $expires]) }}

@endif
</x-slot:intro>
{{ $slot }}
<x-slot:outro>
@if ($layout === 'letter')
{{ __('With best regards,') }}
{{ __('The Cameroon Timber Hub team') }}
@endif
@if ($layout === 'security')
<x-mail::callout :title="__('If this wasn\'t you')">
{{ $notYou ?: __('You can safely ignore this email and no changes will be made. If you are worried about your account, write to :email straight away.', ['email' => App\Support\Mail\MailLinks::SUPPORT]) }}
</x-mail::callout>
@endif
</x-slot:outro>
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{{ $subcopy }}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset
<x-slot:footer>
<x-mail::footer :reason="$reason" :settings="$showSettings" />
</x-slot:footer>
</x-mail::layout>

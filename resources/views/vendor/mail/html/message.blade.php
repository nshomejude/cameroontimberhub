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
    $h1 = 'margin:0 0 18px 0;font-family:Georgia,\'Times New Roman\',serif;font-size:'.($layout === 'notice' ? '20' : '24').'px;line-height:1.3;font-weight:bold;color:#21362b;';
@endphp
<x-mail::layout :preheader="$preheader">
<x-slot:header>
<x-mail::header :url="config('app.url')" :badge="$layout === 'security' ? __('Account security') : null" />
</x-slot:header>
<x-slot:intro>
@if ($subject)
<h1 style="{{ $h1 }}">{{ $subject }}</h1>
@endif
@if ($layout === 'letter')
<p style="margin:0 0 20px 0;font-size:13px;line-height:1.6;color:#6f685b;">{{ now()->translatedFormat('j F Y') }}</p>
<p style="margin:0 0 16px 0;font-size:15px;line-height:1.7;color:#5b554a;">{{ __('Dear :name,', ['name' => $name ?: __('valued member')]) }}</p>
@endif
@if ($layout === 'security' && $expires)
<p style="margin:0 0 16px 0;font-size:14px;line-height:1.6;color:#5b554a;border-left:4px solid #cb9248;padding:8px 12px;background-color:#f4efe3;">{{ __('This link expires in :time.', ['time' => $expires]) }}</p>
@endif
</x-slot:intro>
{!! $slot !!}
<x-slot:outro>
@if ($layout === 'letter')
<p style="margin:24px 0 4px 0;font-size:15px;line-height:1.7;color:#5b554a;">{{ __('With best regards,') }}</p>
<p style="margin:0 0 24px 0;font-size:15px;line-height:1.7;color:#21362b;font-weight:bold;">{{ __('The Cameroon Timber Hub team') }}</p>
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
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset
<x-slot:footer>
<x-mail::footer :reason="$reason" :settings="$showSettings" />
</x-slot:footer>
</x-mail::layout>

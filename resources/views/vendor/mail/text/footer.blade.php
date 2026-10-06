@props(['reason' => null, 'settings' => true])
@php($b = App\Support\Mail\MailLinks::class)
--
{{ __('Questions? Write to') }} {{ $b::SUPPORT }}
{{ $reason ?: __('You are receiving this email because of activity on your Cameroon Timber Hub account.') }}
@if ($settings)
{{ __('Notification settings') }}: {{ $b::notificationSettings() }}
@endif
{{ __('Privacy') }}: {{ $b::privacy() }}
{{ __('Terms') }}: {{ $b::terms() }}
(c) {{ date('Y') }} {{ $b::BRAND }}. {{ __('The B2B marketplace for verified Cameroonian timber.') }}

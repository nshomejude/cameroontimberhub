@props(['reason' => null, 'settings' => true])
@php
    $b = App\Support\Mail\MailLinks::class;
    $lk = 'color:#fbf9f4;text-decoration:underline;';
@endphp
<tr>
<td class="pad footer" bgcolor="#21362b" style="background-color:#21362b;padding:24px 36px;font-family:Georgia,'Times New Roman',serif;font-size:13px;line-height:1.6;color:#e3dcc8;text-align:left;">
<p style="margin:0 0 10px 0;font-size:13px;line-height:1.6;color:#e3dcc8;">{{ __('Questions? Write to') }} <a href="mailto:{{ $b::SUPPORT }}" style="{{ $lk }}">{{ $b::SUPPORT }}</a></p>
<p style="margin:0 0 10px 0;font-size:13px;line-height:1.6;color:#e3dcc8;">{{ $reason ?: __('You are receiving this email because of activity on your Cameroon Timber Hub account.') }}</p>
<p style="margin:0 0 10px 0;font-size:13px;line-height:1.6;color:#e3dcc8;">
@if ($settings)
<a href="{{ $b::notificationSettings() }}" style="{{ $lk }}">{{ __('Notification settings') }}</a> &nbsp;|&nbsp;
@endif
<a href="{{ $b::privacy() }}" style="{{ $lk }}">{{ __('Privacy') }}</a> &nbsp;|&nbsp;
<a href="{{ $b::terms() }}" style="{{ $lk }}">{{ __('Terms') }}</a>
</p>
<p style="margin:0;font-size:12px;line-height:1.6;color:#e3dcc8;">&copy; {{ date('Y') }} {{ $b::BRAND }}. {{ __('The B2B marketplace for verified Cameroonian timber.') }}</p>
</td>
</tr>

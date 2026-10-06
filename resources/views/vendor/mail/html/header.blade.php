@props(['url', 'tagline' => App\Support\Mail\MailLinks::TAGLINE, 'badge' => null])
<tr>
<td class="pad header" bgcolor="#21362b" style="background-color:#21362b;padding:26px 36px;text-align:left;">
<a href="{{ $url }}" style="font-family:Georgia,'Times New Roman',serif;font-size:24px;line-height:1.2;font-weight:bold;color:#fbf9f4;text-decoration:none;">{{ App\Support\Mail\MailLinks::BRAND }}</a>
<div style="font-family:Georgia,'Times New Roman',serif;font-size:13px;line-height:1.5;font-style:italic;color:#e3dcc8;padding-top:4px;">{{ $tagline }}</div>
@if ($badge)
<div style="font-family:Georgia,'Times New Roman',serif;font-size:12px;letter-spacing:1px;text-transform:uppercase;color:#e3dcc8;padding-top:12px;">{{ $badge }}</div>
@endif
</td>
</tr>

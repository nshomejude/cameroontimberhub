@props(['url', 'color' => 'primary', 'align' => 'center'])
<table class="action" align="{{ $align }}" width="100%" cellpadding="0" cellspacing="0" role="presentation" style="margin:24px 0;">
<tr>
<td align="{{ $align }}">
<table border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="btn-cell" bgcolor="{{ $color === 'danger' ? '#9b1c1c' : '#21362b' }}" style="background-color:{{ $color === 'danger' ? '#9b1c1c' : '#21362b' }};border-radius:4px;padding:14px 28px;text-align:center;">
<a href="{{ $url }}" target="_blank" rel="noopener" style="font-family:Georgia,'Times New Roman',serif;font-size:15px;font-weight:bold;line-height:1.2;color:#fbf9f4;text-decoration:none;display:inline-block;">{!! $slot !!}</a>
</td>
</tr>
</table>
</td>
</tr>
</table>

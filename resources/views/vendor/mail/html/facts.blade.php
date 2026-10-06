@props(['rows' => []])
<table class="facts" width="100%" cellpadding="0" cellspacing="0" role="presentation" style="margin:20px 0;border-top:1px solid #ebe3d2;">
@foreach ($rows as $label => $value)
<tr>
<td width="38%" valign="top" style="padding:10px 12px 10px 0;border-bottom:1px solid #ebe3d2;font-size:13px;line-height:1.5;color:#6f685b;">{{ $label }}</td>
<td valign="top" style="padding:10px 0;border-bottom:1px solid #ebe3d2;font-size:15px;line-height:1.5;color:#21362b;font-weight:bold;">{{ $value }}</td>
</tr>
@endforeach
</table>

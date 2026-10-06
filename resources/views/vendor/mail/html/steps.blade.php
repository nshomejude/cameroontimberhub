@props(['items' => []])
<table class="steps" width="100%" cellpadding="0" cellspacing="0" role="presentation" style="margin:20px 0;">
@foreach ($items as $item)
@php
    $title = is_array($item) ? ($item['title'] ?? $item[0] ?? '') : $item;
    $body = is_array($item) ? ($item['body'] ?? $item[1] ?? null) : null;
@endphp
<tr>
<td style="border-left:4px solid #254f35;padding:6px 0 6px 14px;font-size:15px;line-height:1.6;color:#5b554a;">
<strong style="color:#1b3425;">{{ $loop->iteration }}. {{ $title }}</strong>
@if ($body)
<br />{{ $body }}
@endif
</td>
</tr>
<tr><td height="8" style="font-size:0;line-height:8px;">&nbsp;</td></tr>
@endforeach
</table>

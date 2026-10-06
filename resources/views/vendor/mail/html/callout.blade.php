@props(['title' => null])
<table class="callout" width="100%" cellpadding="0" cellspacing="0" role="presentation" style="margin:20px 0;">
<tr>
<td style="border-left:4px solid #254f35;background-color:#f4efe3;padding:14px 16px;font-size:14px;line-height:1.7;color:#5b554a;">
@if ($title)
<strong style="display:block;color:#1b3425;font-size:15px;padding-bottom:4px;">{{ $title }}</strong>
@endif
{{ Illuminate\Mail\Markdown::parse($slot) }}
</td>
</tr>
</table>

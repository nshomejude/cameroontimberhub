@props(['preheader' => null])
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml" lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<title>{{ App\Support\Mail\MailLinks::BRAND }}</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
<meta name="color-scheme" content="light">
<meta name="supported-color-schemes" content="light">
<style>
@media only screen and (max-width: 620px) {
.letter { width: 100% !important; }
.pad { padding-left: 20px !important; padding-right: 20px !important; }
.btn-cell { display: block !important; width: 100% !important; text-align: center !important; }
}
</style>
{!! $head ?? '' !!}
</head>
<body style="margin:0;padding:0;background-color:#fbf9f4;">
@if ($preheader)
<div style="display:none;max-height:0;overflow:hidden;opacity:0;color:#fbf9f4;">{{ $preheader }}</div>
@endif
<table class="wrapper" width="100%" cellpadding="0" cellspacing="0" role="presentation" bgcolor="#fbf9f4" style="background-color:#fbf9f4;">
<tr>
<td align="center" style="padding:24px 8px;">
<!--[if mso]><table role="presentation" width="600" cellpadding="0" cellspacing="0" align="center"><tr><td><![endif]-->
<table class="letter" width="600" cellpadding="0" cellspacing="0" role="presentation" bgcolor="#fbf9f4" style="width:100%;max-width:600px;background-color:#fbf9f4;border:1px solid #ebe3d2;">
{!! $header ?? '' !!}
<tr>
<td class="pad body-cell" style="padding:32px 36px 8px 36px;font-family:Georgia,'Times New Roman',serif;font-size:15px;line-height:1.7;color:#5b554a;">
{!! $intro ?? '' !!}
{!! Illuminate\Mail\Markdown::parse($slot) !!}
{!! $subcopy ?? '' !!}
{!! $outro ?? '' !!}
</td>
</tr>
{!! $footer ?? '' !!}
</table>
<!--[if mso]></td></tr></table><![endif]-->
</td>
</tr>
</table>
</body>
</html>

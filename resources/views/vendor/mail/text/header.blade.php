@props(['url', 'tagline' => App\Support\Mail\MailLinks::TAGLINE, 'badge' => null])
{{ App\Support\Mail\MailLinks::BRAND }}
{{ $tagline }}
@if ($badge)
[{{ $badge }}]
@endif

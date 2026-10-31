@component('mail::message')
# Guides for Cameroonian timber sellers

Hello {{ $company->name }} team,

Following our message about your listing on Cameroon Timber Hub, here are free guides from our Knowledge Centre that buyers ask about most:

@foreach ($articles as $article)
**[{{ $article['title'] }}]({{ $article['url'] }})**<br>
{{ $article['excerpt'] }}

@endforeach
@if ($claimUrl)
@component('mail::button', ['url' => $claimUrl])
Claim my free profile
@endcomponent
@endif

---

Voici quelques guides gratuits de notre centre de connaissances (RDUE/EUDR, Incoterms, chargement de conteneurs), très demandés par les acheteurs. Articles en anglais.

Regards / Cordialement,<br>
Cameroon Timber Hub — {{ config('app.url') }}

<small>[Unsubscribe / Se désabonner]({{ $unsubscribeUrl }})</small>
@endcomponent

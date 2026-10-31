@component('mail::message')
# Your company is listed on Cameroon Timber Hub

Hello {{ $company->name }} team,

**Cameroon Timber Hub** is a business-to-business marketplace for Cameroon's timber sector. It connects Cameroonian forest companies, sawmills, processors, exporters and transporters with buyers in Cameroon and abroad.

**The problem we solve.** Buyers find it hard to locate reliable Cameroonian suppliers and to prove their wood is legal, especially under the EU Deforestation Regulation (EUDR). Honest suppliers struggle to reach those buyers and to stand out from scams that damage the sector's reputation.

**What the platform offers:**

- A public supplier directory and company profiles, searchable by species, region and activity
- Quote requests from buyers, routed to matching suppliers
- Order management, documents and trade assurance with milestone payments
- Document-based verification and badges, so buyers can see who has been checked
- Compliance and traceability tools, including EUDR guidance and QR product verification
- Logistics, messaging and a mobile app

**Your listing.** We built a profile for {{ $company->name }} from public business directories. It is visible now and marked **"Unverified listing"**, because no one from your company has confirmed it yet:

[View your profile]({{ $profileUrl }})

Claim it for free to correct your details, add products and species, receive buyer requests, and start verification to earn a Verified badge.

@component('mail::button', ['url' => $claimUrl])
Claim my profile and sign in
@endcomponent

The button signs you in with this email address and works until {{ $expires }}. If this is not your company, ignore this email. Nothing changes unless you confirm on the page.

---

# Votre entreprise figure sur Cameroon Timber Hub

**Cameroon Timber Hub** est une place de marché B2B de la filière bois camerounaise. Elle met en relation les entreprises forestières, scieries, transformateurs, exportateurs et transporteurs camerounais avec des acheteurs au Cameroun et à l'international.

Les acheteurs peinent à trouver des fournisseurs fiables et à prouver la légalité du bois (notamment avec le règlement européen RDUE/EUDR) ; les fournisseurs sérieux peinent à les atteindre. Nous proposons un annuaire public, des demandes de devis, la gestion des commandes et la garantie commerciale, la vérification documentaire avec badges, des outils de conformité et de traçabilité, la logistique et une application mobile.

Nous avons créé la fiche de {{ $company->name }} à partir d'annuaires publics. Elle est visible et marquée **« non vérifiée »**. Réclamez-la gratuitement pour corriger vos informations, recevoir des demandes d'acheteurs et lancer la vérification :

@component('mail::button', ['url' => $claimUrl])
Réclamer ma fiche
@endcomponent

Regards / Cordialement,<br>
Cameroon Timber Hub — {{ config('app.url') }}

<small>You received this because this address is published for {{ $company->name }} in a public business directory. [Unsubscribe / Se désabonner]({{ $unsubscribeUrl }})</small>
@endcomponent

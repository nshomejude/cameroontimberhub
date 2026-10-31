<x-layouts.app title="Claim your company profile">
    <section class="mx-auto max-w-xl px-4 py-20 text-center">
        <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-forest-50 text-forest-600">
            <x-heroicon-o-building-office-2 class="h-7 w-7" />
        </span>
        @if ($usable)
            <h1 class="mt-6 font-display text-3xl font-semibold text-forest-950">Claim {{ $invite->company->name }}</h1>
            <p class="mt-3 text-ink-soft">You will be signed in as <strong>{{ $invite->email }}</strong> and become the owner of this company's profile on Cameroon Timber Hub. Claiming is free.</p>
            <p class="mt-2 text-ink-soft">Réclamez gratuitement la fiche de votre entreprise : vous serez connecté avec cette adresse et deviendrez propriétaire du profil.</p>
            <form method="POST" action="{{ $action }}" class="mt-8">
                @csrf
                <button type="submit" class="inline-flex items-center gap-2 rounded-full bg-forest-700 px-6 py-3 text-sm font-semibold text-white transition hover:bg-forest-600">
                    Claim and sign in / Réclamer et se connecter <x-heroicon-m-arrow-right class="h-4 w-4" />
                </button>
            </form>
            <p class="mt-6 text-sm text-ink-soft">Not your company? Ignore this page. Nothing changes unless you press the button.</p>
        @else
            <h1 class="mt-6 font-display text-3xl font-semibold text-forest-950">This link can no longer be used</h1>
            <p class="mt-3 text-ink-soft">The profile has already been claimed, or this invitation expired. Sign in, or contact us if you need help.</p>
            <a href="/dashboard/login" class="mt-8 inline-flex items-center gap-2 rounded-full bg-forest-700 px-6 py-3 text-sm font-semibold text-white transition hover:bg-forest-600">Sign in</a>
        @endif
    </section>
</x-layouts.app>

<x-layouts.app title="Email preferences">
    <section class="mx-auto max-w-xl px-4 py-20 text-center">
        @if ($done)
            <h1 class="font-display text-3xl font-semibold text-forest-950">You're unsubscribed</h1>
            <p class="mt-3 text-ink-soft">{{ $invite->email }} won't receive more emails about this listing. / Vous ne recevrez plus d'e-mails à ce sujet.</p>
        @else
            <h1 class="font-display text-3xl font-semibold text-forest-950">Stop these emails?</h1>
            <p class="mt-3 text-ink-soft">Stop Cameroon Timber Hub emails to {{ $invite->email }} about your company listing.</p>
            <form method="POST" action="{{ request()->fullUrl() }}" class="mt-8">
                @csrf
                <button type="submit" class="rounded-full bg-forest-700 px-6 py-3 text-sm font-semibold text-white transition hover:bg-forest-600">Unsubscribe / Se désabonner</button>
            </form>
        @endif
    </section>
</x-layouts.app>

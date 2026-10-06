<div class="bg-sand-50 px-5 py-16 lg:py-24">
    <div class="mx-auto w-full max-w-xl rounded-3xl border border-sand-200 bg-white p-8 text-center shadow-sm lg:p-12">
        <p class="text-[1.0625rem] font-bold uppercase tracking-[0.11em] text-forest-700">{{ $code }}</p>
        <h1 class="mt-3 text-[1.75rem] font-bold tracking-tight text-forest-800">{{ $heading }}</h1>
        <p class="mt-3 text-[1.125rem] leading-relaxed text-ink-soft">{{ $message }}</p>
        <a href="{{ url('/') }}"
           class="mt-8 inline-flex items-center justify-center rounded-xl bg-forest-700 px-6 py-3.5 text-[1.125rem] font-semibold text-white transition hover:bg-forest-600">
            Back to the home page
        </a>
    </div>
</div>

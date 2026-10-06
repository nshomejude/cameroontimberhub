@php
    $benefits = [
        ['icon' => 'building-storefront', 'title' => __('site.sme.benefit_1_title'), 'text' => __('site.sme.benefit_1_text').($hasFreePlan ? ' '.__('site.sme.benefit_1_free') : '')],
        ['icon' => 'shield-check', 'title' => __('site.sme.benefit_2_title'), 'text' => __('site.sme.benefit_2_text')],
        ['icon' => 'document-text', 'title' => __('site.sme.benefit_3_title'), 'text' => __('site.sme.benefit_3_text')],
    ];
    $steps = [
        ['title' => __('site.sme.step_1_title'), 'text' => __('site.sme.step_1_text')],
        ['title' => __('site.sme.step_2_title'), 'text' => __('site.sme.step_2_text')],
        ['title' => __('site.sme.step_3_title'), 'text' => __('site.sme.step_3_text')],
        ['title' => __('site.sme.step_4_title'), 'text' => __('site.sme.step_4_text')],
    ];
    $waDigits = preg_replace('/\D/', '', (string) $whatsapp);
@endphp

<x-layouts.app
    :title="__('site.sme.title')"
    :description="__('site.sme.description')">

    <section class="bg-forest-900" aria-labelledby="sme-heading">
        <div class="mx-auto max-w-[80rem] px-5 py-12 lg:px-8 lg:py-16">
            <p class="text-[0.9375rem] font-bold uppercase tracking-[0.12em] text-forest-200">{{ __('site.sme.eyebrow') }}</p>
            <h1 id="sme-heading" class="mt-3 max-w-[40rem] text-[2.1rem] font-bold leading-[1.12] tracking-tight text-white lg:text-[3rem]">
                {{ __('site.sme.h1') }}
            </h1>
            <p class="mt-5 max-w-[40rem] text-[1.125rem] leading-relaxed text-sand-100">{{ __('site.sme.intro') }}</p>
            <div class="mt-7 flex flex-wrap gap-3">
                <a href="{{ route('register') }}"
                   class="inline-flex items-center gap-2.5 rounded-lg bg-timber-400 px-7 py-3.5 text-[1.0625rem] font-semibold text-forest-950 transition hover:bg-timber-300">
                    <x-heroicon-o-user-plus class="h-5 w-5" /> {{ __('site.sme.cta_register') }}
                </a>
                <a href="{{ route('contact') }}"
                   class="inline-flex items-center gap-2.5 rounded-lg border border-white/60 px-7 py-3.5 text-[1.0625rem] font-semibold text-white transition hover:bg-white/10">
                    <x-heroicon-o-envelope class="h-5 w-5" /> {{ __('site.sme.cta_contact') }}
                </a>
            </div>
        </div>
    </section>

    <section class="bg-white" aria-labelledby="sme-benefits">
        <div class="mx-auto max-w-[80rem] px-5 py-12 lg:px-8">
            <h2 id="sme-benefits" class="text-[1.5rem] font-bold tracking-tight text-ink">{{ __('site.sme.benefits_heading') }}</h2>
            <ul class="mt-6 grid gap-4 sm:grid-cols-3">
                @foreach ($benefits as $benefit)
                    <li class="rounded-xl bg-white p-5 ring-1 ring-sand-300/70">
                        <span class="flex h-11 w-11 items-center justify-center rounded-lg bg-forest-50 text-forest-700">
                            <x-dynamic-component :component="'heroicon-o-'.$benefit['icon']" class="h-6 w-6" />
                        </span>
                        <h3 class="mt-3 text-[1.0625rem] font-bold text-ink">{{ $benefit['title'] }}</h3>
                        <p class="mt-1.5 text-[0.9375rem] leading-relaxed text-ink-soft">{{ $benefit['text'] }}</p>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>

    <section class="bg-sand-100" aria-labelledby="sme-steps">
        <div class="mx-auto max-w-[80rem] px-5 py-12 lg:px-8">
            <h2 id="sme-steps" class="text-[1.5rem] font-bold tracking-tight text-ink">{{ __('site.sme.steps_heading') }}</h2>
            <ol class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($steps as $i => $step)
                    <li class="rounded-xl bg-white p-5 ring-1 ring-sand-300/70">
                        <span class="flex h-9 w-9 items-center justify-center rounded-full bg-forest-700 text-[1rem] font-bold text-white" aria-hidden="true">{{ $i + 1 }}</span>
                        <h3 class="mt-3 text-[1.0625rem] font-bold text-ink">{{ $step['title'] }}</h3>
                        <p class="mt-1.5 text-[0.9375rem] leading-relaxed text-ink-soft">{{ $step['text'] }}</p>
                    </li>
                @endforeach
            </ol>
            <div class="mt-8 flex flex-wrap gap-3">
                <a href="{{ route('register') }}" class="inline-flex rounded-lg bg-forest-700 px-6 py-3 text-[1.0625rem] font-semibold text-white transition hover:bg-forest-800">{{ __('site.sme.cta_register') }}</a>
                <a href="{{ route('contact') }}" class="inline-flex rounded-lg border border-forest-700 px-6 py-3 text-[1.0625rem] font-semibold text-forest-800 transition hover:bg-forest-50">{{ __('site.sme.cta_contact') }}</a>
            </div>
        </div>
    </section>

    <section class="bg-white">
        <div class="mx-auto max-w-[80rem] px-5 py-12 lg:px-8">
            @if ($phone || $waDigits !== '')
                <h2 class="text-[1.25rem] font-bold text-ink">{{ __('site.sme.help_heading') }}</h2>
                <p class="mt-1.5 text-[1.0625rem] text-ink-soft">{{ __('site.sme.help_text') }}</p>
                <ul class="mt-3 flex flex-wrap gap-x-6 gap-y-2 text-[1.0625rem] font-medium">
                    @if ($phone)
                        <li><a class="text-forest-800 underline-offset-2 hover:underline" href="tel:{{ preg_replace('/[^0-9+]/', '', $phone) }}">{{ $phone }}</a></li>
                    @endif
                    @if ($waDigits !== '')
                        <li><a class="text-forest-800 underline-offset-2 hover:underline" href="https://wa.me/{{ $waDigits }}" target="_blank" rel="noopener noreferrer">{{ __('site.header.whatsapp') }}</a></li>
                    @endif
                </ul>
            @endif

            <ul class="mt-6 flex flex-wrap gap-x-6 gap-y-2 text-[1.0625rem] font-medium">
                <li><a class="text-forest-800 underline-offset-2 hover:underline" href="{{ route('about') }}#how-we-verify">{{ __('site.sme.verification_link') }}</a></li>
                <li><a class="text-forest-800 underline-offset-2 hover:underline" href="{{ route('pricing') }}">{{ __('site.sme.pricing_link') }}</a></li>
                @if ($hasApp)
                    <li><a class="text-forest-800 underline-offset-2 hover:underline" href="{{ route('mobile.app') }}">{{ __('site.sme.app_link') }}</a></li>
                @endif
            </ul>

            <p class="mt-8 max-w-[46rem] text-[0.9375rem] leading-relaxed text-ink-soft">{{ __('site.sme.note') }}</p>
        </div>
    </section>
</x-layouts.app>

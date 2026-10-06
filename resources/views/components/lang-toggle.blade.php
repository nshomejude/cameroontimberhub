@props([
    // 'bar' = on the dark utility bar, 'header' = on the white header.
    'variant' => 'header',
    'labels' => [],
    // Show the "More" dropdown with the other locales (the mobile drawer lists them all).
    'more' => true,
])

@php
    $current = app()->getLocale();
    $dark = $variant === 'bar';
    $moreLocales = $more ? collect($labels)->except(['fr', 'en']) : collect();

    $btn = fn (bool $active) => implode(' ', [
        'rounded px-2 py-1 text-xs font-semibold leading-none transition focus-visible:outline-2 focus-visible:outline-offset-1',
        $dark
            ? ($active ? 'bg-white text-bark-800' : 'text-white hover:bg-white/15 focus-visible:outline-white')
            : ($active ? 'bg-forest-700 text-white' : 'text-ink hover:bg-sand-100 focus-visible:outline-forest-700'),
    ]);
@endphp

<div {{ $attributes->class(['flex items-center gap-1']) }} role="group" aria-label="{{ __('site.header.language') }}"
     x-data="{ moreOpen: false }" @keydown.escape.window="moreOpen = false">
    @foreach (['fr' => 'FR', 'en' => 'EN'] as $code => $short)
        <form method="POST" action="{{ route('locale.set', $code) }}">
            @csrf
            <button type="submit" lang="{{ $code }}" aria-pressed="{{ $current === $code ? 'true' : 'false' }}"
                    title="{{ __('site.header.switch_to', ['language' => $labels[$code] ?? $short]) }}"
                    class="{{ $btn($current === $code) }}">{{ $short }}</button>
        </form>
    @endforeach

    @if ($moreLocales->isNotEmpty())
        <div class="relative">
            <button type="button" @click="moreOpen = !moreOpen" :aria-expanded="moreOpen ? 'true' : 'false'"
                    class="{{ $btn(! in_array($current, ['fr', 'en'], true)) }} flex items-center gap-0.5">
                {{ __('site.header.more_languages') }}<x-heroicon-m-chevron-down class="h-3 w-3" />
            </button>
            <div x-show="moreOpen" x-cloak x-transition.opacity @click.outside="moreOpen = false"
                 class="absolute right-0 top-full z-50 mt-1 w-36 rounded-lg border border-sand-200 bg-white py-1 text-left shadow-lg">
                @foreach ($moreLocales as $code => $label)
                    <form method="POST" action="{{ route('locale.set', $code) }}">
                        @csrf
                        <button type="submit" lang="{{ str_replace('_', '-', $code) }}" aria-pressed="{{ $current === $code ? 'true' : 'false' }}" @class([
                            'block w-full px-3 py-1.5 text-left text-sm text-ink transition hover:bg-sand-100 hover:text-forest-700',
                            'font-semibold text-forest-700' => $current === $code,
                        ])>{{ $label }}</button>
                    </form>
                @endforeach
            </div>
        </div>
    @endif
</div>

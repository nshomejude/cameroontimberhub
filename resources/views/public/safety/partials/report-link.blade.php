{{-- Discreet report link. Hidden from guests and from members of the owning company. --}}
@auth
    @php
        $reporter = auth()->user();
        $isOwn = $ownerCompanyId && $reporter->companies()->whereKey($ownerCompanyId)->exists();
    @endphp
    @unless ($isOwn)
        <div class="mx-auto max-w-[1400px] px-4 pb-24 pt-4 text-right lg:px-6 lg:pb-6">
            <a href="{{ route('safety.report.create', ['type' => $kind, 'id' => $id]) }}"
               class="text-[0.9375rem] text-ink-soft underline transition hover:text-red-700">{{ $label }}</a>
        </div>
    @endunless
@endauth

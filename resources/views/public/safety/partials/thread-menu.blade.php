{{-- Block / report controls for a thread header. Works without JS (<details>). --}}
@php
    // One query either way (this renders inside a query-budgeted thread view).
    $blockedExists = 'exists (select 1 from user_blocks b where b.blocker_id = ? and b.blocked_id = users.id) as is_blocked';
    if ((int) $conversation->user_id === (int) $user->getKey()) {
        $counterpartyUser = $conversation->company?->users()
            ->select('users.*')->selectRaw($blockedExists, [$user->getKey()])
            ->orderByDesc('company_user.is_primary')->first();
    } else {
        $counterpartyUser = $conversation->user;
        $counterpartyUser?->setAttribute('is_blocked', \App\Models\UserBlock::where('blocker_id', $user->getKey())->where('blocked_id', $counterpartyUser->getKey())->exists());
    }
    $isBlocked = (bool) ($counterpartyUser?->getAttribute('is_blocked'));
    $returnPath = '/'.ltrim(request()->path(), '/');
@endphp
@if ($counterpartyUser && ! $counterpartyUser->is($user))
    <details class="relative shrink-0">
        <summary class="flex h-10 w-10 cursor-pointer list-none items-center justify-center rounded-full text-ink-soft transition hover:bg-sand-100 [&::-webkit-details-marker]:hidden"
                 aria-label="{{ __('safety_web.report') }} / {{ __('safety_web.block_user') }}">
            <x-heroicon-o-ellipsis-vertical class="h-5 w-5" aria-hidden="true" />
        </summary>
        <div class="absolute right-0 z-20 mt-1 w-72 space-y-3 rounded-2xl border border-sand-200 bg-white p-4 text-[1rem] shadow-lg">
            <a href="{{ route('safety.report.create', ['type' => 'conversation', 'id' => $conversation->getKey()]) }}"
               class="block font-semibold text-forest-700 underline">{{ __('safety_web.report_conversation') }}</a>

            @if ($isBlocked)
                <form method="POST" action="{{ route('safety.unblock', $counterpartyUser) }}">
                    @csrf
                    @method('DELETE')
                    <input type="hidden" name="return" value="{{ $returnPath }}">
                    <button type="submit" class="font-semibold text-forest-700 underline">{{ __('safety_web.unblock') }}</button>
                </form>
            @else
                <details>
                    <summary class="cursor-pointer font-semibold text-red-700 underline">{{ __('safety_web.block_user') }}</summary>
                    <form method="POST" action="{{ route('safety.block', $counterpartyUser) }}" class="mt-2 space-y-2">
                        @csrf
                        <input type="hidden" name="return" value="{{ $returnPath }}">
                        <p class="font-semibold text-ink">{{ __('safety_web.block_confirm_title') }}</p>
                        <p class="text-[0.9375rem] text-ink-soft">{{ __('safety_web.block_confirm_body') }}</p>
                        <button type="submit" class="rounded-full bg-red-700 px-4 py-2 text-[0.9375rem] font-semibold text-white">{{ __('safety_web.block_confirm_button') }}</button>
                    </form>
                </details>
            @endif
        </div>
    </details>
@endif

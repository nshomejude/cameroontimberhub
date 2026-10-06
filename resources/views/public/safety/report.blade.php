<x-layouts.app :title="__('safety_web.form_title')" :noindex="true">
    <div class="bg-sand-50 px-5 py-12 lg:py-16">
        <div class="mx-auto w-full max-w-lg rounded-3xl border border-sand-200 bg-white p-7 shadow-sm lg:p-10">
            <h1 class="text-[1.5rem] font-bold tracking-tight text-forest-800">{{ __('safety_web.form_title') }}</h1>
            <p class="mt-3 text-[1.0625rem] leading-relaxed text-ink-soft">{{ __('safety_web.form_intro') }}</p>

            @if (session('status'))
                <div role="status" class="mt-5 rounded-xl border border-forest-200 bg-forest-50 px-4 py-3 text-[1rem] text-forest-700">
                    {{ session('status') }}
                </div>
            @endif

            @if ($errors->has('target'))
                <div role="alert" class="mt-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-[1rem] text-red-700">
                    {{ $errors->first('target') }}
                </div>
            @endif

            <p class="mt-6 text-[0.9375rem] font-bold uppercase tracking-[0.12em] text-ink-soft">{{ __('safety_web.reporting') }}</p>
            <p class="mt-1 text-[1.125rem] font-semibold text-ink">{{ $targetLabel }}</p>

            <form method="POST" action="{{ route('safety.report.store') }}" class="mt-6 space-y-6">
                @csrf
                <input type="hidden" name="type" value="{{ $kind->value }}">
                <input type="hidden" name="id" value="{{ $targetId }}">

                <fieldset>
                    <legend class="text-[1.0625rem] font-medium text-ink">{{ __('safety_web.reason_legend') }}</legend>
                    <div class="mt-2 space-y-2">
                        @foreach ($reasons as $reason)
                            <label class="flex items-center gap-3 text-[1.0625rem] text-ink">
                                <input type="radio" name="reason" value="{{ $reason->value }}" required
                                       class="h-5 w-5 border-sand-300 text-forest-700 focus:ring-forest-500"
                                       @checked(old('reason') === $reason->value)>
                                {{ __('safety_web.reason.'.$reason->value) }}
                            </label>
                        @endforeach
                    </div>
                    @error('reason') <p class="mt-1 text-[0.9375rem] text-red-700">{{ $message }}</p> @enderror
                </fieldset>

                <div>
                    <label for="note" class="block text-[1.0625rem] font-medium text-ink">{{ __('safety_web.note_label') }}</label>
                    <textarea id="note" name="note" rows="4" maxlength="1000"
                              class="mt-1 w-full rounded-xl border border-sand-300 bg-sand-50 px-4 py-2.5 text-[1.0625rem] text-ink outline-none focus:border-forest-500">{{ old('note') }}</textarea>
                    <p class="mt-1 text-[0.9375rem] text-ink-soft">{{ __('safety_web.note_hint') }}</p>
                    @error('note') <p class="mt-1 text-[0.9375rem] text-red-700">{{ $message }}</p> @enderror
                </div>

                <div class="flex flex-wrap items-center gap-4">
                    <button type="submit" class="inline-flex items-center rounded-full bg-forest-700 px-5 py-2.5 text-[1.0625rem] font-semibold text-white transition hover:bg-forest-600">
                        {{ __('safety_web.submit') }}
                    </button>
                    <a href="{{ url()->previous() }}" class="text-[1.0625rem] font-semibold text-forest-700 underline">{{ __('safety_web.cancel') }}</a>
                </div>
            </form>
        </div>
    </div>
</x-layouts.app>

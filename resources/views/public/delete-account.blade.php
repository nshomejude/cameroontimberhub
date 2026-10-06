<x-layouts.app
    :title="__('site.delete_account.meta_title')"
    :description="__('site.delete_account.meta_description')"
    :breadcrumbs="$breadcrumbs">

    <div class="bg-sand-50 px-5 py-12 lg:py-20">
        <div class="mx-auto w-full max-w-3xl rounded-3xl border border-sand-200 bg-white p-7 shadow-sm lg:p-10">
            <h1 class="text-[1.75rem] font-bold tracking-tight text-forest-800">{{ __('site.delete_account.heading') }}</h1>
            <p class="mt-3 text-[1.0625rem] leading-relaxed text-ink-soft">{{ __('site.delete_account.intro') }}</p>

            <section class="mt-8" aria-labelledby="da-app">
                <h2 id="da-app" class="text-[1.25rem] font-semibold text-forest-800">{{ __('site.delete_account.app_heading') }}</h2>
                <p class="mt-2 text-[1.0625rem] leading-relaxed text-ink-soft">{{ __('site.delete_account.app_steps') }}</p>
            </section>

            <section class="mt-8" aria-labelledby="da-web">
                <h2 id="da-web" class="text-[1.25rem] font-semibold text-forest-800">{{ __('site.delete_account.web_heading') }}</h2>
                <ol class="mt-2 list-decimal space-y-2 pl-6 text-[1.0625rem] leading-relaxed text-ink-soft">
                    <li>{{ __('site.delete_account.web_step_1') }}</li>
                    <li>{{ __('site.delete_account.web_step_2') }}</li>
                    <li>{!! __('site.delete_account.web_step_3', ['link' => '<a href="'.e(route('account.delete')).'" class="font-semibold text-forest-700 underline">'.e(__('site.delete_account.web_link_text')).'</a>']) !!}</li>
                    <li>{{ __('site.delete_account.web_step_4') }}</li>
                </ol>
                <p class="mt-3 text-[1.0625rem] leading-relaxed text-ink-soft">{{ __('site.delete_account.export_note') }}</p>
            </section>

            <section class="mt-8" aria-labelledby="da-deleted">
                <h2 id="da-deleted" class="text-[1.25rem] font-semibold text-forest-800">{{ __('site.delete_account.deleted_heading') }}</h2>
                <p class="mt-2 text-[1.0625rem] leading-relaxed text-ink-soft">{{ __('site.delete_account.deleted_intro') }}</p>
                <ul class="mt-3 list-disc space-y-1.5 pl-6 text-[1.0625rem] leading-relaxed text-ink-soft">
                    @foreach (__('site.delete_account.deleted_items') as $item)
                        <li>{{ $item }}</li>
                    @endforeach
                </ul>
            </section>

            <p class="mt-8 text-[1.0625rem] leading-relaxed text-ink-soft">{{ __('datarequest.delete_account_link_hint') }}
                <a href="{{ route('contact', ['topic' => 'data_deletion']) }}" class="font-semibold text-forest-700 underline">{{ __('datarequest.delete_account_link') }}</a></p>

            <section class="mt-8" aria-labelledby="da-kept">
                <h2 id="da-kept" class="text-[1.25rem] font-semibold text-forest-800">{{ __('site.delete_account.kept_heading') }}</h2>
                <p class="mt-2 text-[1.0625rem] leading-relaxed text-ink-soft">{{ __('site.delete_account.kept_text') }}</p>
            </section>

            <section class="mt-8" aria-labelledby="da-blocked">
                <h2 id="da-blocked" class="text-[1.25rem] font-semibold text-forest-800">{{ __('site.delete_account.blocked_heading') }}</h2>
                <p class="mt-2 text-[1.0625rem] leading-relaxed text-ink-soft">{{ __('site.delete_account.blocked_owner') }}</p>
                <p class="mt-3 text-[1.0625rem] leading-relaxed text-ink-soft">{{ __('site.delete_account.blocked_staff') }}</p>
            </section>

            <section class="mt-8" aria-labelledby="da-contact">
                <h2 id="da-contact" class="text-[1.25rem] font-semibold text-forest-800">{{ __('site.delete_account.contact_heading') }}</h2>
                <p class="mt-2 text-[1.0625rem] leading-relaxed text-ink-soft">{!! __('site.delete_account.contact_text', ['email' => '<a href="mailto:'.e($email).'" class="font-semibold text-forest-700 underline">'.e($email).'</a>']) !!}</p>
            </section>

            <section class="mt-8" aria-labelledby="da-irreversible">
                <h2 id="da-irreversible" class="text-[1.25rem] font-semibold text-forest-800">{{ __('site.delete_account.irreversible_heading') }}</h2>
                <p class="mt-2 text-[1.0625rem] leading-relaxed text-ink-soft">{{ __('site.delete_account.irreversible_text') }}</p>
            </section>
        </div>
    </div>
</x-layouts.app>

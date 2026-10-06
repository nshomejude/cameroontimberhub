<x-layouts.app
    title="Email address"
    description="Confirm a new email address for your Cameroon Timber Hub account."
    :noindex="true">

    <div class="bg-sand-50 px-5 py-12 lg:py-20">
        <div class="mx-auto w-full max-w-md rounded-3xl border border-sand-200 bg-white p-7 text-center shadow-sm lg:p-10">
            <h1 class="text-[1.5rem] font-bold tracking-tight text-forest-800">
                {{ $ok ? 'Email address updated' : 'Link not valid' }}
            </h1>
            <p class="mt-2 text-[1.125rem] leading-relaxed text-ink-soft">
                @if ($ok)
                    Your account email is now <strong>{{ $email }}</strong>. Use it the next time you sign in; you can return to the app now.
                @else
                    This confirmation link is invalid, expired or has already been used. Request the change again from the app.
                @endif
            </p>
        </div>
    </div>
</x-layouts.app>

<x-layouts.app
    title="Verify your email"
    description="Confirm your email address to start trading on Cameroon Timber Hub."
    :noindex="true">

    <div class="bg-sand-50 px-5 py-12 lg:py-20">
        <div class="mx-auto w-full max-w-md rounded-3xl border border-sand-200 bg-white p-7 shadow-sm lg:p-10">
            <a href="{{ route('home') }}" class="mb-6 flex justify-center">
                <img src="/brand/logo-600.png" alt="Cameroon Timber Hub" class="h-14 w-auto" width="600" height="200">
            </a>

            <h1 class="text-center text-[1.5rem] font-bold tracking-tight text-forest-800">Verify your email address</h1>
            <p class="mt-2 text-center text-[1.125rem] leading-relaxed text-ink-soft">
                We sent a verification link to <strong>{{ auth()->user()->email }}</strong>.
                Open it to confirm your address. You need a verified email to request quotes, quote, order or message suppliers.
            </p>

            @if (session('status'))
                <p role="status" class="mt-6 rounded-xl border border-forest-200 bg-forest-50 px-4 py-3 text-[1.0625rem] text-forest-800">
                    {{ session('status') }}
                </p>
            @endif

            <form method="POST" action="{{ route('verification.send') }}" class="mt-6">
                @csrf
                <button type="submit"
                        class="flex w-full items-center justify-center gap-2.5 rounded-xl bg-forest-800 px-6 py-3.5 text-[1.125rem] font-semibold text-white transition hover:bg-forest-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-forest-600">
                    <x-heroicon-o-paper-airplane class="h-5 w-5" aria-hidden="true" />
                    Resend verification email
                </button>
            </form>

            <form method="POST" action="{{ route('logout') }}" class="mt-7 text-center">
                @csrf
                <button type="submit" class="text-[1.0625rem] font-semibold text-forest-700 underline-offset-2 hover:underline">Sign out</button>
            </form>
        </div>
    </div>
</x-layouts.app>

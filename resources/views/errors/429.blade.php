<x-layouts.app title="Too many requests" description="Please slow down and try again." :noindex="true">
    @include('errors._body', ['code' => '429', 'heading' => 'Too many requests', 'message' => 'You are doing that a little too quickly. Please wait a moment and try again.'])
</x-layouts.app>

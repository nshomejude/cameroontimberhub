<x-layouts.app title="Your session expired" description="This page timed out." :noindex="true">
    @include('errors._body', ['code' => '419', 'heading' => 'Your session expired', 'message' => 'For your security this page timed out. Please go back, refresh the page and try again.'])
</x-layouts.app>

<x-layouts.app title="Something went wrong" description="An unexpected error occurred." :noindex="true">
    @include('errors._body', ['code' => '500', 'heading' => 'Something went wrong', 'message' => 'An unexpected error occurred on our side. We have been notified. Please try again shortly.'])
</x-layouts.app>

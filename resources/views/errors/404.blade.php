<x-layouts.app title="Page not found" description="We could not find the page you were looking for." :noindex="true">
    @include('errors._body', ['code' => '404', 'heading' => 'Page not found', 'message' => 'We could not find the page you were looking for. It may have moved, or the link may be incorrect.'])
</x-layouts.app>

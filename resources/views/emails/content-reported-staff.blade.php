<x-mail::message layout="notice" :subject="$heading" :reason="$why">
<x-mail::facts :rows="$rows" />

<x-mail::button :url="$url">{{ $action }}</x-mail::button>
</x-mail::message>

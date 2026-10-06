@props(['items' => []])
@foreach ($items as $item)
@php
    $title = is_array($item) ? ($item['title'] ?? $item[0] ?? '') : $item;
    $body = is_array($item) ? ($item['body'] ?? $item[1] ?? null) : null;
@endphp
{{ $loop->iteration }}. {{ $title }}@if ($body) - {{ $body }}@endif

@endforeach

@props([
    'icon' => 'bi-inbox',
    'title',
    'description' => null,
])

<div {{ $attributes->merge(['class' => 'text-center py-5 px-3 border rounded bg-white']) }}>
    <i class="bi {{ $icon }} fs-2 text-muted d-block mb-2" aria-hidden="true"></i>
    <h2 class="h6 mb-1">{{ $title }}</h2>
    @if ($description)
        <p class="text-muted small mb-3 mx-auto wr-prose">{{ $description }}</p>
    @endif
    @isset($action)
        <div>{{ $action }}</div>
    @endisset
</div>

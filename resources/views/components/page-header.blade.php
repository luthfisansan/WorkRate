@props([
    'title',
    'subtitle' => null,
])

<div {{ $attributes->merge(['class' => 'd-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 pb-3 mb-4 border-bottom']) }}>
    <div>
        <h1 class="h4 mb-0">{{ $title }}</h1>
        @if ($subtitle)
            <p class="text-muted small mb-0 mt-1 wr-prose">{{ $subtitle }}</p>
        @endif
    </div>

    @isset($actions)
        <div class="d-flex flex-wrap align-items-center gap-2">
            {{ $actions }}
        </div>
    @endisset
</div>

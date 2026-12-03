@php
    $flashes = [
        ['key' => 'success', 'class' => 'alert-success', 'icon' => 'bi-check-circle-fill', 'role' => 'status'],
        ['key' => 'status', 'class' => 'alert-info', 'icon' => 'bi-info-circle-fill', 'role' => 'status'],
        ['key' => 'info', 'class' => 'alert-info', 'icon' => 'bi-info-circle-fill', 'role' => 'status'],
        ['key' => 'warning', 'class' => 'alert-warning', 'icon' => 'bi-exclamation-triangle-fill', 'role' => 'alert'],
        ['key' => 'error', 'class' => 'alert-danger', 'icon' => 'bi-x-circle-fill', 'role' => 'alert'],
    ];
@endphp

@foreach ($flashes as $flash)
    @if (session()->has($flash['key']))
        <div
            class="alert {{ $flash['class'] }} alert-dismissible fade show d-flex align-items-start gap-2 mb-3"
            role="{{ $flash['role'] }}"
        >
            <i class="bi {{ $flash['icon'] }} flex-shrink-0 mt-1" aria-hidden="true"></i>
            <div class="flex-grow-1">{{ session($flash['key']) }}</div>
            <button
                type="button"
                class="btn-close"
                data-bs-dismiss="alert"
                aria-label="Tutup pemberitahuan"
            ></button>
        </div>
    @endif
@endforeach

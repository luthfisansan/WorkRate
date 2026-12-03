@props([
    'status',
])

@php
    $map = [
        'active' => ['label' => 'Aktif', 'class' => 'text-bg-success'],
        'inactive' => ['label' => 'Nonaktif', 'class' => 'text-bg-secondary'],
        'suspended' => ['label' => 'Ditangguhkan', 'class' => 'text-bg-danger'],
        'probation' => ['label' => 'Masa Percobaan', 'class' => 'text-bg-info'],
        'contract' => ['label' => 'Kontrak', 'class' => 'text-bg-primary'],
        'resigned' => ['label' => 'Mengundurkan Diri', 'class' => 'text-bg-secondary'],
        'terminated' => ['label' => 'Diberhentikan', 'class' => 'text-bg-danger'],
    ];

    $resolved = $map[$status] ?? ['label' => ucfirst((string) $status), 'class' => 'text-bg-light border text-dark'];
@endphp

<span {{ $attributes->merge(['class' => 'badge '.$resolved['class']]) }}>
    {{ $resolved['label'] }}
</span>

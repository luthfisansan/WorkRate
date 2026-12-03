@extends('layouts.app')

@section('title', $template ? 'Editor Template: '.$template->name : 'Buat Template Penilaian')

@php
    $editorCategories = old('categories', $initialCategories);
    $formAction = $template ? route('assessment-templates.update', $template) : route('assessment-templates.store');
@endphp

@section('content')
    <x-page-header
        :title="$template ? $template->name.' (v'.$template->version.')' : 'Buat Template Penilaian'"
        :subtitle="$template ? 'Jabatan: '.($template->position?->name ?? '—').' · Atur bobot kategori dan indikator hingga tepat 100%.' : 'Susun kategori, indikator penilaian, sumber data otomatis/manual/hibrida, dan bobot SAW.'"
    >
        <x-slot:actions>
            <a href="{{ route('assessment-templates.index') }}" class="btn btn-sm btn-outline-secondary">
                Kembali ke Daftar
            </a>
            @if ($template && ! $isUsedInPeriod && $template->status === \App\Domain\Assessment\Enums\TemplateStatus::Draft)
                @can('update', $template)
                    <form method="POST" action="{{ route('assessment-templates.activate', $template) }}">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-success">
                            Aktifkan Template
                        </button>
                    </form>
                @endcan
            @endif
        </x-slot:actions>
    </x-page-header>

    @if ($isUsedInPeriod)
        <div class="alert alert-warning small d-flex align-items-center gap-2">
            <i class="bi bi-shield-lock-fill" aria-hidden="true"></i>
            <div>
                Template versi <strong>v{{ $template->version }}</strong> sudah digunakan oleh periode penilaian sehingga tidak dapat dimutasi di tempat.
                Menyimpan perubahan dari editor ini otomatis membuat <strong>versi baru (v{{ $template->version + 1 }})</strong> dari salinan tanpa mengubah versi yang sedang berjalan.
            </div>
        </div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger small">
            <div class="fw-semibold mb-1">Periksa konfigurasi template:</div>
            <ul class="mb-0 ps-3">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form
        method="POST"
        action="{{ $formAction }}"
        x-data="{
            categories: @js($editorCategories),
            calculators: @js($calculators),
            addCategory() {
                this.categories.push({
                    name: '',
                    weight: '0.00',
                    indicators: [this.blankIndicator()]
                });
            },
            removeCategory(catIndex) {
                this.categories.splice(catIndex, 1);
            },
            blankIndicator() {
                return {
                    name: '',
                    weight: '100.00',
                    source_type: 'automatic',
                    criterion_type: 'benefit',
                    calculator_key: 'task_on_time_rate',
                    minimum_value: '',
                    maximum_value: '',
                    scale_values: []
                };
            },
            addIndicator(catIndex) {
                this.categories[catIndex].indicators.push(this.blankIndicator());
            },
            removeIndicator(catIndex, indIndex) {
                this.categories[catIndex].indicators.splice(indIndex, 1);
            },
            addScaleValue(catIndex, indIndex) {
                const ind = this.categories[catIndex].indicators[indIndex];
                if (!Array.isArray(ind.scale_values)) {
                    ind.scale_values = [];
                }
                ind.scale_values.push({ score_value: '1', label: '', description: '' });
            },
            removeScaleValue(catIndex, indIndex, valIndex) {
                this.categories[catIndex].indicators[indIndex].scale_values.splice(valIndex, 1);
            },
            onSourceTypeChange(ind) {
                if (ind.source_type === 'manual' && (!Array.isArray(ind.scale_values) || ind.scale_values.length === 0)) {
                    ind.scale_values = [
                        { score_value: '1', label: 'Kurang', description: '' },
                        { score_value: '3', label: 'Baik', description: '' },
                        { score_value: '5', label: 'Sangat Baik', description: '' }
                    ];
                }
                if ((ind.source_type === 'automatic' || ind.source_type === 'hybrid') && !ind.calculator_key) {
                    ind.calculator_key = 'task_on_time_rate';
                }
            },
            onCalculatorChange(ind) {
                const found = this.calculators.find(c => c.key === ind.calculator_key);
                if (found) {
                    ind.criterion_type = found.default_criterion_type;
                }
            },
            categoryTotal() {
                return this.categories.reduce((sum, cat) => sum + (parseFloat(cat.weight) || 0), 0);
            },
            indicatorTotal(cat) {
                return (cat.indicators || []).reduce((sum, ind) => sum + (parseFloat(ind.weight) || 0), 0);
            },
            finalWeight(cat, ind) {
                const c = parseFloat(cat.weight) || 0;
                const i = parseFloat(ind.weight) || 0;
                return (c * i) / 100;
            },
            isExact100(val) {
                return Math.abs(val - 100) < 0.005;
            }
        }"
    >
        @csrf
        @if ($template)
            @method('PUT')
        @endif

        <div class="row g-3">
            <div class="col-lg-4">
                <div class="border rounded bg-white p-3 mb-3">
                    <h2 class="h6 mb-3">Identitas Template</h2>

                    <div class="mb-2">
                        <label for="name" class="form-label small mb-1">Nama Template</label>
                        <input
                            type="text"
                            id="name"
                            name="name"
                            value="{{ old('name', $template?->name) }}"
                            class="form-control form-control-sm"
                            placeholder="Mis. Evaluasi Software Engineer"
                            required
                        >
                    </div>

                    <div class="mb-2">
                        <label for="position_id" class="form-label small mb-1">Jabatan</label>
                        <select id="position_id" name="position_id" class="form-select form-select-sm" required>
                            <option value="">Pilih jabatan...</option>
                            @foreach ($positions as $position)
                                <option value="{{ $position->id }}" @selected((int) old('position_id', $template?->position_id) === $position->id)>
                                    {{ $position->name }} ({{ $position->code }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="mb-3">
                        <label for="status" class="form-label small mb-1">Status</label>
                        <select id="status" name="status" class="form-select form-select-sm" required>
                            @foreach ($statusOptions as $value => $label)
                                <option value="{{ $value }}" @selected(old('status', $template?->status?->value ?? 'active') === $value)>
                                    {{ $label }}
                                </option>
                            @endforeach
                        </select>
                        <div class="form-text small">Status <strong>Aktif</strong> mensyaratkan total bobot kategori dan setiap kategori indikator tepat 100%.</div>
                    </div>

                    <button type="submit" class="btn btn-sm btn-primary w-100">
                        @if ($isUsedInPeriod)
                            Simpan sebagai Versi Baru (v{{ $template->version + 1 }})
                        @elseif ($template)
                            Simpan Perubahan Template
                        @else
                            Simpan Template Baru
                        @endif
                    </button>
                </div>

                <div class="border rounded bg-white p-3">
                    <h2 class="h6 mb-2">Ringkasan Penjumlahan Bobot</h2>
                    <div class="d-flex justify-content-between align-items-center small py-2 border-bottom">
                        <span>Total Bobot Kategori</span>
                        <span
                            class="fw-semibold tabular-nums"
                            :class="isExact100(categoryTotal()) ? 'text-success' : 'text-danger'"
                            x-text="categoryTotal().toFixed(2) + '% / 100.00%'"
                        ></span>
                    </div>

                    <div class="mt-2 d-flex flex-column gap-1 small">
                        <template x-for="(cat, idx) in categories" :key="'sum-' + idx">
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="text-truncate me-2" x-text="cat.name || ('Kategori #' + (idx + 1))"></span>
                                <span
                                    class="tabular-nums fw-medium text-nowrap"
                                    :class="isExact100(indicatorTotal(cat)) ? 'text-success' : 'text-danger'"
                                    x-text="indicatorTotal(cat).toFixed(2) + '%'"
                                ></span>
                            </div>
                        </template>
                    </div>
                </div>
            </div>

            <div class="col-lg-8">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                    <h2 class="h6 mb-0">Kategori &amp; Indikator Penilaian</h2>
                    <button type="button" class="btn btn-sm btn-outline-primary text-nowrap" @click="addCategory()">
                        + Tambah Kategori
                    </button>
                </div>

                <div class="d-flex flex-column gap-3">
                    <template x-for="(cat, catIndex) in categories" :key="'cat-' + catIndex">
                        <div class="border rounded bg-white p-3">
                            <div class="row g-2 align-items-end pb-3 border-bottom mb-3">
                                <div class="col-sm-6">
                                    <label class="form-label small mb-1" x-text="'Nama Kategori #' + (catIndex + 1)"></label>
                                    <input
                                        type="text"
                                        :name="'categories[' + catIndex + '][name]'"
                                        x-model="cat.name"
                                        class="form-control form-control-sm"
                                        placeholder="Mis. Produktivitas Kerja"
                                        required
                                    >
                                </div>
                                <div class="col-6 col-sm-3">
                                    <label class="form-label small mb-1">Bobot Kategori (%)</label>
                                    <input
                                        type="number"
                                        step="0.01"
                                        min="0"
                                        max="100"
                                        :name="'categories[' + catIndex + '][weight]'"
                                        x-model="cat.weight"
                                        class="form-control form-control-sm text-end tabular-nums"
                                        required
                                    >
                                </div>
                                <div class="col-6 col-sm-3 d-flex justify-content-end gap-1">
                                    <button type="button" class="btn btn-sm btn-outline-primary text-nowrap" @click="addIndicator(catIndex)">
                                        + Indikator
                                    </button>
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-outline-danger"
                                        @click="removeCategory(catIndex)"
                                        x-show="categories.length > 1"
                                        aria-label="Hapus kategori"
                                    >
                                        <i class="bi bi-trash" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </div>

                            <div class="d-flex flex-wrap justify-content-between align-items-center small mb-2">
                                <span class="text-muted">Daftar Indikator Kategori</span>
                                <span
                                    class="tabular-nums fw-medium"
                                    :class="isExact100(indicatorTotal(cat)) ? 'text-success' : 'text-danger'"
                                >
                                    Jumlah Bobot Indikator: <span x-text="indicatorTotal(cat).toFixed(2)"></span>% / 100.00%
                                </span>
                            </div>

                            <div class="d-flex flex-column gap-2">
                                <template x-for="(ind, indIndex) in cat.indicators" :key="'ind-' + catIndex + '-' + indIndex">
                                    <div class="border rounded p-3 bg-light-subtle">
                                        <div class="row g-2 align-items-end mb-2">
                                            <div class="col-md-5">
                                                <label class="form-label small mb-1">Nama Indikator</label>
                                                <input
                                                    type="text"
                                                    :name="'categories[' + catIndex + '][indicators][' + indIndex + '][name]'"
                                                    x-model="ind.name"
                                                    class="form-control form-control-sm"
                                                    placeholder="Mis. Ketepatan Waktu Task"
                                                    required
                                                >
                                            </div>
                                            <div class="col-6 col-md-2">
                                                <label class="form-label small mb-1">Bobot (%)</label>
                                                <input
                                                    type="number"
                                                    step="0.01"
                                                    min="0"
                                                    max="100"
                                                    :name="'categories[' + catIndex + '][indicators][' + indIndex + '][weight]'"
                                                    x-model="ind.weight"
                                                    class="form-control form-control-sm text-end tabular-nums"
                                                    required
                                                >
                                            </div>
                                            <div class="col-6 col-md-3">
                                                <div class="small text-muted mb-1">Bobot Akhir SAW</div>
                                                <div class="badge text-bg-light border text-dark tabular-nums w-100 py-2" x-text="finalWeight(cat, ind).toFixed(2) + '%'"></div>
                                            </div>
                                            <div class="col-md-2 text-md-end">
                                                <button
                                                    type="button"
                                                    class="btn btn-sm btn-outline-danger"
                                                    @click="removeIndicator(catIndex, indIndex)"
                                                    x-show="cat.indicators.length > 1"
                                                >
                                                    Hapus
                                                </button>
                                            </div>
                                        </div>

                                        <div class="row g-2 mb-2">
                                            <div class="col-md-4">
                                                <label class="form-label small mb-1">Sumber Data</label>
                                                <select
                                                    :name="'categories[' + catIndex + '][indicators][' + indIndex + '][source_type]'"
                                                    x-model="ind.source_type"
                                                    @change="onSourceTypeChange(ind)"
                                                    class="form-select form-select-sm"
                                                >
                                                    @foreach ($sourceTypes as $value => $label)
                                                        <option value="{{ $value }}">{{ $label }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label small mb-1">Tipe Kriteria</label>
                                                <select
                                                    :name="'categories[' + catIndex + '][indicators][' + indIndex + '][criterion_type]'"
                                                    x-model="ind.criterion_type"
                                                    class="form-select form-select-sm"
                                                >
                                                    @foreach ($criterionTypes as $value => $label)
                                                        <option value="{{ $value }}">{{ $label }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="col-md-4" x-show="ind.source_type === 'automatic' || ind.source_type === 'hybrid'">
                                                <label class="form-label small mb-1">Kalkulator Sistem</label>
                                                <select
                                                    :name="'categories[' + catIndex + '][indicators][' + indIndex + '][calculator_key]'"
                                                    x-model="ind.calculator_key"
                                                    @change="onCalculatorChange(ind)"
                                                    class="form-select form-select-sm"
                                                >
                                                    <option value="">Pilih kalkulator...</option>
                                                    <template x-for="calc in calculators" :key="calc.key">
                                                        <option :value="calc.key" x-text="calc.label"></option>
                                                    </template>
                                                </select>
                                            </div>
                                        </div>

                                        <div class="row g-2 mb-2" x-show="ind.source_type === 'hybrid' || ind.source_type === 'automatic'">
                                            <div class="col-6">
                                                <label class="form-label small mb-1">Nilai Minimum (opsional kecuali Hibrida)</label>
                                                <input
                                                    type="number"
                                                    step="0.01"
                                                    :name="'categories[' + catIndex + '][indicators][' + indIndex + '][minimum_value]'"
                                                    x-model="ind.minimum_value"
                                                    class="form-control form-control-sm tabular-nums"
                                                    placeholder="Mis. 0"
                                                >
                                            </div>
                                            <div class="col-6">
                                                <label class="form-label small mb-1">Nilai Maksimum (opsional kecuali Hibrida)</label>
                                                <input
                                                    type="number"
                                                    step="0.01"
                                                    :name="'categories[' + catIndex + '][indicators][' + indIndex + '][maximum_value]'"
                                                    x-model="ind.maximum_value"
                                                    class="form-control form-control-sm tabular-nums"
                                                    placeholder="Mis. 100"
                                                >
                                            </div>
                                        </div>

                                        <div class="pt-2 border-top" x-show="ind.source_type === 'manual'">
                                            <div class="d-flex justify-content-between align-items-center mb-2">
                                                <span class="small fw-medium">Pilihan Skala Nilai Manual</span>
                                                <button type="button" class="btn btn-sm btn-outline-secondary" @click="addScaleValue(catIndex, indIndex)">
                                                    + Tambah Skala
                                                </button>
                                            </div>
                                            <template x-for="(scale, valIndex) in (ind.scale_values || [])" :key="'val-' + catIndex + '-' + indIndex + '-' + valIndex">
                                                <div class="row g-2 align-items-center mb-1">
                                                    <div class="col-3">
                                                        <input
                                                            type="number"
                                                            step="0.01"
                                                            :name="'categories[' + catIndex + '][indicators][' + indIndex + '][scale_values][' + valIndex + '][score_value]'"
                                                            x-model="scale.score_value"
                                                            class="form-control form-control-sm text-end tabular-nums"
                                                            placeholder="Nilai"
                                                        >
                                                    </div>
                                                    <div class="col-4">
                                                        <input
                                                            type="text"
                                                            :name="'categories[' + catIndex + '][indicators][' + indIndex + '][scale_values][' + valIndex + '][label]'"
                                                            x-model="scale.label"
                                                            class="form-control form-control-sm"
                                                            placeholder="Label (mis. Baik)"
                                                        >
                                                    </div>
                                                    <div class="col-4">
                                                        <input
                                                            type="text"
                                                            :name="'categories[' + catIndex + '][indicators][' + indIndex + '][scale_values][' + valIndex + '][description]'"
                                                            x-model="scale.description"
                                                            class="form-control form-control-sm"
                                                            placeholder="Deskripsi"
                                                        >
                                                    </div>
                                                    <div class="col-1 text-end">
                                                        <button
                                                            type="button"
                                                            class="btn btn-sm btn-outline-danger"
                                                            @click="removeScaleValue(catIndex, indIndex, valIndex)"
                                                            x-show="(ind.scale_values || []).length > 1"
                                                        >
                                                            &times;
                                                        </button>
                                                    </div>
                                                </div>
                                            </template>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </form>
@endsection

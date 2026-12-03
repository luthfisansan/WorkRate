<div class="row g-3">
    <div class="col-md-4">
        <x-form-field
            name="code"
            label="Kode Proyek"
            :value="$project->code ?? null"
            :required="true"
            placeholder="Contoh: WR-CORE"
            help="Unik per perusahaan."
        />
    </div>
    <div class="col-md-8">
        <x-form-field
            name="name"
            label="Nama Proyek"
            :value="$project->name ?? null"
            :required="true"
            placeholder="Contoh: Pengembangan Sistem Penilaian"
        />
    </div>
</div>

<div class="row g-3">
    <div class="col-md-6 mb-3">
        <label for="department_id" class="form-label fw-medium">
            Departemen Pengelola <span class="text-danger" aria-hidden="true">*</span>
        </label>
        <select
            name="department_id"
            id="department_id"
            class="form-select @error('department_id') is-invalid @enderror"
            required
        >
            <option value="">Pilih departemen...</option>
            @foreach ($departments as $row)
                @php $dept = $row['department']; @endphp
                <option
                    value="{{ $dept->id }}"
                    @selected((string) old('department_id', $project->department_id ?? '') === (string) $dept->id)
                >
                    {{ str_repeat('— ', $row['depth']) }}{{ $dept->name }} ({{ $dept->code }})
                </option>
            @endforeach
        </select>
        @error('department_id')
            <div class="invalid-feedback d-block">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-md-6 mb-3">
        <label for="status" class="form-label fw-medium">
            Status Proyek <span class="text-danger" aria-hidden="true">*</span>
        </label>
        <select
            name="status"
            id="status"
            class="form-select @error('status') is-invalid @enderror"
            required
        >
            @foreach ($statuses as $itemStatus)
                <option
                    value="{{ $itemStatus->value }}"
                    @selected(old('status', isset($project) ? $project->status->value : 'active') === $itemStatus->value)
                >
                    {{ $itemStatus->label() }}
                </option>
            @endforeach
        </select>
        @error('status')
            <div class="invalid-feedback d-block">{{ $message }}</div>
        @enderror
    </div>
</div>

<div class="row g-3">
    <div class="col-md-6">
        <x-form-field
            name="start_date"
            type="date"
            label="Tanggal Mulai"
            :value="isset($project) ? $project->start_date?->toDateString() : null"
        />
    </div>
    <div class="col-md-6">
        <x-form-field
            name="end_date"
            type="date"
            label="Tanggal Selesai"
            :value="isset($project) ? $project->end_date?->toDateString() : null"
        />
    </div>
</div>

<div class="mb-4">
    <label for="description" class="form-label fw-medium">Deskripsi Proyek</label>
    <textarea
        name="description"
        id="description"
        rows="3"
        class="form-control @error('description') is-invalid @enderror"
        placeholder="Ruang lingkup dan tujuan proyek..."
    >{{ old('description', $project->description ?? '') }}</textarea>
    @error('description')
        <div class="invalid-feedback d-block">{{ $message }}</div>
    @enderror
</div>

<div class="d-flex justify-content-end gap-2 pt-3 border-top">
    <a href="{{ isset($project) ? route('projects.show', $project) : route('projects.index') }}" class="btn btn-outline-secondary">Batal</a>
    <button type="submit" class="btn btn-primary">{{ $submitLabel }}</button>
</div>

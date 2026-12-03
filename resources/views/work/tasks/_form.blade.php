<div class="row g-3">
    <div class="col-md-6 mb-3">
        <label for="project_id" class="form-label fw-medium">
            Proyek <span class="text-danger" aria-hidden="true">*</span>
        </label>
        <select
            name="project_id"
            id="project_id"
            class="form-select @error('project_id') is-invalid @enderror"
            required
        >
            <option value="">Pilih proyek...</option>
            @foreach ($projects as $proj)
                <option
                    value="{{ $proj->id }}"
                    @selected((string) old('project_id', $task->project_id ?? ($defaultProjectId ?? '')) === (string) $proj->id)
                >
                    {{ $proj->name }} ({{ $proj->code }})
                </option>
            @endforeach
        </select>
        @error('project_id')
            <div class="invalid-feedback d-block">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-md-6">
        <x-form-field
            name="task_code"
            label="Kode Task"
            :value="$task->task_code ?? null"
            :required="true"
            placeholder="Contoh: WR-101"
            help="Unik per perusahaan."
        />
    </div>
</div>

<x-form-field
    name="title"
    label="Judul Task"
    :value="$task->title ?? null"
    :required="true"
    placeholder="Contoh: Integrasi formulir absensi bulanan"
/>

<div class="row g-3">
    <div class="col-md-4 mb-3">
        <label for="priority" class="form-label fw-medium">
            Prioritas <span class="text-danger" aria-hidden="true">*</span>
        </label>
        <select name="priority" id="priority" class="form-select @error('priority') is-invalid @enderror" required>
            @foreach ($priorities as $itemPriority)
                <option
                    value="{{ $itemPriority->value }}"
                    @selected(old('priority', isset($task) ? $task->priority->value : 'medium') === $itemPriority->value)
                >
                    {{ $itemPriority->label() }}
                </option>
            @endforeach
        </select>
        @error('priority')
            <div class="invalid-feedback d-block">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-md-4 mb-3">
        <label for="complexity" class="form-label fw-medium">
            Kompleksitas <span class="text-danger" aria-hidden="true">*</span>
        </label>
        <select name="complexity" id="complexity" class="form-select @error('complexity') is-invalid @enderror" required>
            @foreach ($complexities as $itemComplexity)
                <option
                    value="{{ $itemComplexity->value }}"
                    @selected(old('complexity', isset($task) ? $task->complexity->value : 'moderate') === $itemComplexity->value)
                >
                    {{ $itemComplexity->label() }}
                </option>
            @endforeach
        </select>
        @error('complexity')
            <div class="invalid-feedback d-block">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-md-4">
        <x-form-field
            name="effort_points"
            type="number"
            step="0.01"
            min="0"
            label="Effort Points"
            :value="isset($task) ? $task->effort_points : '10.00'"
            :required="true"
            help="Total poin kontribusi assignee tidak boleh melebihi angka ini."
        />
    </div>
</div>

<div class="row g-3">
    <div class="col-md-6">
        <x-form-field
            name="due_at"
            type="datetime-local"
            label="Tenggat Waktu"
            :value="isset($task) && $task->due_at ? $task->due_at->format('Y-m-d\TH:i') : null"
        />
    </div>
    <div class="col-md-6 mb-3">
        <label class="form-label fw-medium d-block">Label Task</label>
        @php
            $selectedLabels = array_map('intval', old('label_ids', isset($task) ? $task->labels->pluck('id')->all() : []));
        @endphp
        <div class="d-flex flex-wrap gap-2">
            @forelse ($labels as $label)
                <div class="form-check form-check-inline border rounded px-2 py-1 m-0">
                    <input
                        class="form-check-input ms-0 me-1"
                        type="checkbox"
                        name="label_ids[]"
                        id="label_{{ $label->id }}"
                        value="{{ $label->id }}"
                        @checked(in_array($label->id, $selectedLabels, true))
                    >
                    <label class="form-check-label small" for="label_{{ $label->id }}">{{ $label->name }}</label>
                </div>
            @empty
                <span class="text-muted small">Belum ada label tersedia.</span>
            @endforelse
        </div>
    </div>
</div>

<div class="mb-4">
    <label for="description" class="form-label fw-medium">Deskripsi Task</label>
    <textarea
        name="description"
        id="description"
        rows="4"
        class="form-control @error('description') is-invalid @enderror"
        placeholder="Rincian pekerjaan dan kriteria selesai..."
    >{{ old('description', $task->description ?? '') }}</textarea>
    @error('description')
        <div class="invalid-feedback d-block">{{ $message }}</div>
    @enderror
</div>

<div class="d-flex justify-content-end gap-2 pt-3 border-top">
    <a href="{{ isset($task) ? route('tasks.show', $task) : route('tasks.index') }}" class="btn btn-outline-secondary">Batal</a>
    <button type="submit" class="btn btn-primary">{{ $submitLabel }}</button>
</div>

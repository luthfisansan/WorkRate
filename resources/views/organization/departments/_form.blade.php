<div class="row g-3">
    <div class="col-md-8">
        <x-form-field
            name="name"
            label="Nama Departemen"
            :value="$department->name ?? null"
            :required="true"
            placeholder="Contoh: Pengembangan Produk"
        />
    </div>
    <div class="col-md-4">
        <x-form-field
            name="code"
            label="Kode"
            :value="$department->code ?? null"
            :required="true"
            placeholder="Contoh: ENG"
            help="Unik per perusahaan."
        />
    </div>
</div>

<div class="mb-4">
    <label for="parent_id" class="form-label fw-medium">Departemen Induk</label>
    <select
        name="parent_id"
        id="parent_id"
        class="form-select @error('parent_id') is-invalid @enderror"
    >
        <option value="">— Tanpa Induk (Unit Utama)</option>
        @foreach ($parentOptions as $row)
            @php
                $option = $row['department'];
                $prefix = str_repeat('— ', $row['depth']);
            @endphp
            <option
                value="{{ $option->id }}"
                @selected((string) old('parent_id', $department->parent_id ?? '') === (string) $option->id)
            >
                {{ $prefix }}{{ $option->name }} ({{ $option->code }})
            </option>
        @endforeach
    </select>
    @error('parent_id')
        <div class="invalid-feedback d-block">{{ $message }}</div>
    @enderror
    <div class="form-text">Opsional. Pilih departemen di atasnya bila merupakan sub-departemen.</div>
</div>

<div class="d-flex justify-content-end gap-2 pt-3 border-top">
    <a href="{{ route('departments.index') }}" class="btn btn-outline-secondary">Batal</a>
    <button type="submit" class="btn btn-primary">{{ $submitLabel }}</button>
</div>

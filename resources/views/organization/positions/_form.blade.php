<div class="row g-3">
    <div class="col-md-8">
        <x-form-field
            name="name"
            label="Nama Jabatan"
            :value="$position->name ?? null"
            :required="true"
            placeholder="Contoh: Software Engineer"
        />
    </div>
    <div class="col-md-4">
        <x-form-field
            name="code"
            label="Kode"
            :value="$position->code ?? null"
            :required="true"
            placeholder="Contoh: SWE"
            help="Unik per perusahaan."
        />
    </div>
</div>

<div class="mb-4">
    <label for="description" class="form-label fw-medium">Deskripsi Jabatan</label>
    <textarea
        name="description"
        id="description"
        rows="3"
        class="form-control @error('description') is-invalid @enderror"
        placeholder="Ringkasan tanggung jawab utama jabatan ini..."
    >{{ old('description', $position->description ?? '') }}</textarea>
    @error('description')
        <div class="invalid-feedback d-block">{{ $message }}</div>
    @enderror
</div>

<div class="d-flex justify-content-end gap-2 pt-3 border-top">
    <a href="{{ route('positions.index') }}" class="btn btn-outline-secondary">Batal</a>
    <button type="submit" class="btn btn-primary">{{ $submitLabel }}</button>
</div>

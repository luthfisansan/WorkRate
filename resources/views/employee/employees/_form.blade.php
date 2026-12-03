<div class="row g-3">
    <div class="col-md-4">
        <x-form-field
            name="employee_number"
            label="Nomor Induk Karyawan"
            :value="$employee->employee_number ?? null"
            :required="true"
            placeholder="Contoh: NST-004"
            help="Unik per perusahaan."
        />
    </div>
    <div class="col-md-8">
        <x-form-field
            name="name"
            label="Nama Lengkap Karyawan"
            :value="$employee->name ?? null"
            :required="true"
            placeholder="Contoh: Siti Rahmawati"
            help="Sumber nama resmi karyawan di seluruh laporan dan penilaian."
        />
    </div>
</div>

<div class="row g-3">
    <div class="col-md-6 mb-3">
        <label for="department_id" class="form-label fw-medium">
            Departemen <span class="text-danger" aria-hidden="true">*</span>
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
                    @selected((string) old('department_id', $employee->department_id ?? '') === (string) $dept->id)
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
        <label for="position_id" class="form-label fw-medium">
            Jabatan <span class="text-danger" aria-hidden="true">*</span>
        </label>
        <select
            name="position_id"
            id="position_id"
            class="form-select @error('position_id') is-invalid @enderror"
            required
        >
            <option value="">Pilih jabatan...</option>
            @foreach ($positions as $position)
                <option
                    value="{{ $position->id }}"
                    @selected((string) old('position_id', $employee->position_id ?? '') === (string) $position->id)
                >
                    {{ $position->name }} ({{ $position->code }})
                </option>
            @endforeach
        </select>
        @error('position_id')
            <div class="invalid-feedback d-block">{{ $message }}</div>
        @enderror
    </div>
</div>

<div class="row g-3">
    <div class="col-md-4">
        <x-form-field
            name="join_date"
            type="date"
            label="Tanggal Masuk"
            :value="isset($employee) ? $employee->join_date?->toDateString() : now()->toDateString()"
            :required="true"
        />
    </div>

    <div class="col-md-4 mb-3">
        <label for="employment_status" class="form-label fw-medium">
            Status Kepegawaian <span class="text-danger" aria-hidden="true">*</span>
        </label>
        <select
            name="employment_status"
            id="employment_status"
            class="form-select @error('employment_status') is-invalid @enderror"
            required
        >
            @foreach ($statusLabels as $key => $label)
                <option
                    value="{{ $key }}"
                    @selected(old('employment_status', $employee->employment_status ?? 'active') === $key)
                >
                    {{ $label }}
                </option>
            @endforeach
        </select>
        @error('employment_status')
            <div class="invalid-feedback d-block">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-md-4 mb-3">
        <label for="user_id" class="form-label fw-medium">Akun Pengguna (Opsional)</label>
        <select
            name="user_id"
            id="user_id"
            class="form-select @error('user_id') is-invalid @enderror"
        >
            <option value="">— Belum tertaut akun</option>
            @foreach ($userOptions as $member)
                <option
                    value="{{ $member->user_id }}"
                    @selected((string) old('user_id', $employee->user_id ?? '') === (string) $member->user_id)
                >
                    {{ $member->user?->name }} ({{ $member->user?->email }})
                </option>
            @endforeach
        </select>
        @error('user_id')
            <div class="invalid-feedback d-block">{{ $message }}</div>
        @enderror
        <div class="form-text">Satu akun hanya dapat ditautkan ke satu karyawan di perusahaan ini.</div>
    </div>
</div>

<div class="d-flex justify-content-end gap-2 pt-3 border-top">
    <a href="{{ isset($employee) ? route('employees.show', $employee) : route('employees.index') }}" class="btn btn-outline-secondary">Batal</a>
    <button type="submit" class="btn btn-primary">{{ $submitLabel }}</button>
</div>

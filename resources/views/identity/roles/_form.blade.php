@php
    $selectedIds = array_map('intval', old('permission_ids', $selectedPermissionIds ?? []));
@endphp

<div class="row g-3 mb-4">
    <div class="col-md-6">
        <x-form-field
            name="name"
            label="Nama Role"
            :value="$role->name ?? null"
            :required="true"
            placeholder="Contoh: Kepala Divisi"
        />
    </div>
    <div class="col-md-6">
        <x-form-field
            name="code"
            label="Kode Role"
            :value="$role->code ?? null"
            :required="true"
            placeholder="Contoh: division_head"
            help="Gunakan huruf kecil, angka, dan garis bawah (_)."
        />
    </div>
</div>

<div class="mb-4">
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-1 mb-2">
        <h2 class="h6 mb-0">Matriks Permission per Modul</h2>
        <span class="text-muted small">Pilih izin yang dimiliki role ini di perusahaan aktif.</span>
    </div>

    @error('permission_ids.*')
        <div class="alert alert-danger small py-2">{{ $message }}</div>
    @enderror

    <div class="row g-3">
        @foreach ($permissionGroups as $moduleKey => $group)
            <div class="col-md-6">
                <div
                    class="border rounded p-3 h-100"
                    x-data="{
                        toggleModule(checked) {
                            $el.querySelectorAll('input[type=checkbox].wr-perm-check').forEach((el) => {
                                el.checked = checked;
                            });
                        }
                    }"
                >
                    <div class="d-flex align-items-center justify-content-between pb-2 mb-2 border-bottom">
                        <span class="fw-semibold small">{{ $group['label'] }}</span>
                        <div class="btn-group btn-group-sm" role="group">
                            <button type="button" class="btn btn-outline-secondary py-0 px-2" @click="toggleModule(true)">
                                Semua
                            </button>
                            <button type="button" class="btn btn-outline-secondary py-0 px-2" @click="toggleModule(false)">
                                Kosongkan
                            </button>
                        </div>
                    </div>

                    <div class="d-flex flex-column gap-2">
                        @foreach ($group['permissions'] as $permission)
                            <div class="form-check mb-0">
                                <input
                                    class="form-check-input wr-perm-check"
                                    type="checkbox"
                                    name="permission_ids[]"
                                    value="{{ $permission->id }}"
                                    id="perm_{{ $permission->id }}"
                                    @checked(in_array($permission->id, $selectedIds, true))
                                >
                                <label class="form-check-label small" for="perm_{{ $permission->id }}">
                                    <span class="fw-medium d-block">{{ $permission->name }}</span>
                                    <code class="text-muted">{{ $permission->code }}</code>
                                </label>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        @endforeach
    </div>
</div>

<div class="d-flex justify-content-end gap-2 pt-3 border-top">
    <a href="{{ route('company.roles.index') }}" class="btn btn-outline-secondary">Batal</a>
    <button type="submit" class="btn btn-primary">{{ $submitLabel }}</button>
</div>

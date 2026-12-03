# Domain: Organization

Menangani struktur organisasi multi-perusahaan, konteks perusahaan aktif, departemen, dan jabatan.

## Batas Tanggung Jawab
- Data perusahaan (`companies`) dan isolasi konteks tenant berdasarkan `company_id`.
- Hierarki departemen (`departments`) dan daftar jabatan (`positions`).
- Middleware validasi keanggotaan perusahaan aktif.

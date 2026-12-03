# Domain: Identity

Menangani autentikasi, akun pengguna (`users`), hak akses berbasis peran dan izin (`roles`, `permissions`, `role_permissions`), serta keanggotaan pengguna pada perusahaan (`company_users`, `company_user_roles`).

## Batas Tanggung Jawab
- Autentikasi (login, logout, reset kata sandi); registrasi publik dinonaktifkan.
- Validasi status aktif akun (`is_active`) dan sesi pengguna.
- Pengelolaan role dan permission lintas maupun per perusahaan (tahap berikutnya).

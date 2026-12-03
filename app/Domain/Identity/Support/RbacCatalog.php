<?php

namespace App\Domain\Identity\Support;

use App\Domain\Identity\Models\Permission;

class RbacCatalog
{
    public const ROLE_SUPER_ADMIN = 'super_admin';

    public const ROLE_COMPANY_ADMIN = 'company_admin';

    public const ROLE_HRD = 'hrd';

    public const ROLE_SUPERVISOR = 'supervisor';

    public const ROLE_EMPLOYEE = 'employee';

    public const COMPANY_DEFAULT_ROLE_CODES = [
        self::ROLE_COMPANY_ADMIN,
        self::ROLE_HRD,
        self::ROLE_SUPERVISOR,
        self::ROLE_EMPLOYEE,
    ];

    /**
     * Daftar seluruh permission resmi WorkRate (format modul.aksi).
     *
     * @return array<string, array{name: string, module: string, platform_only?: bool}>
     */
    public static function permissions(): array
    {
        return [
            'users.view' => ['name' => 'Melihat daftar anggota & akun', 'module' => 'users'],
            'users.manage' => ['name' => 'Mengelola anggota, akun, status, & role', 'module' => 'users'],
            'roles.view' => ['name' => 'Melihat daftar role perusahaan', 'module' => 'roles'],
            'roles.manage' => ['name' => 'Mengelola role & matriks permission', 'module' => 'roles'],

            'organization.view' => ['name' => 'Melihat profil perusahaan, departemen, & jabatan', 'module' => 'organization'],
            'organization.manage' => ['name' => 'Mengelola departemen, jabatan, & pengaturan perusahaan', 'module' => 'organization'],

            'employees.view' => ['name' => 'Melihat data karyawan', 'module' => 'employees'],
            'employees.manage' => ['name' => 'Mengelola data karyawan & relasi atasan', 'module' => 'employees'],

            'projects.view' => ['name' => 'Melihat daftar proyek', 'module' => 'projects'],
            'projects.manage' => ['name' => 'Mengelola proyek & anggota proyek', 'module' => 'projects'],
            'tasks.view' => ['name' => 'Melihat daftar task & worklog', 'module' => 'tasks'],
            'tasks.create' => ['name' => 'Membuat task baru', 'module' => 'tasks'],
            'tasks.assign' => ['name' => 'Menugaskan & mengatur poin kontribusi task', 'module' => 'tasks'],
            'tasks.manage' => ['name' => 'Mengubah, menugaskan, & menghapus task', 'module' => 'tasks'],
            'tasks.review' => ['name' => 'Mereview hasil pekerjaan task', 'module' => 'tasks'],
            'worklogs.create' => ['name' => 'Mencatat worklog pada task', 'module' => 'worklogs'],

            'attendance.view' => ['name' => 'Melihat jadwal, absensi, cuti, & lembur', 'module' => 'attendance'],
            'attendance.record' => ['name' => 'Mencatat & mengoreksi absensi karyawan', 'module' => 'attendance'],
            'attendance.manage_schedules' => ['name' => 'Mengelola jadwal kerja', 'module' => 'attendance'],
            'attendance.override_locked' => ['name' => 'Mengubah absensi pada periode penilaian terkunci', 'module' => 'attendance'],
            'leave.request' => ['name' => 'Mengajukan cuti & izin', 'module' => 'leave'],
            'leave.approve' => ['name' => 'Menyetujui atau menolak cuti & izin', 'module' => 'leave'],
            'overtime.request' => ['name' => 'Mengajukan lembur', 'module' => 'overtime'],
            'overtime.approve' => ['name' => 'Menyetujui atau menolak lembur', 'module' => 'overtime'],

            'assessments.view_own' => ['name' => 'Melihat hasil penilaian milik sendiri (approved)', 'module' => 'assessments'],
            'assessments.view_all' => ['name' => 'Melihat seluruh data penilaian perusahaan', 'module' => 'assessments'],
            'assessments.templates.manage' => ['name' => 'Mengelola template, kategori, & indikator penilaian', 'module' => 'assessments'],
            'assessments.periods.manage' => ['name' => 'Mengelola periode penilaian triwulanan', 'module' => 'assessments'],
            'assessments.evaluate' => ['name' => 'Mengisi evaluasi penilaian karyawan', 'module' => 'assessments'],
            'assessments.approve' => ['name' => 'Menyetujui atau menolak penilaian', 'module' => 'assessments'],
            'assessments.lock' => ['name' => 'Mengunci penilaian & akses koreksi terkunci', 'module' => 'assessments'],
            'assessments.override_locked' => ['name' => 'Mengubah data penilaian yang sudah dikunci', 'module' => 'assessments'],

            'assessments.view_ranking' => ['name' => 'Melihat hasil perhitungan & peringkat SAW', 'module' => 'dss'],
            'assessments.calculate' => ['name' => 'Menjalankan perhitungan peringkat SAW', 'module' => 'dss'],

            'reports.view' => ['name' => 'Melihat rekap laporan kinerja & absensi', 'module' => 'reports'],
            'reports.export' => ['name' => 'Mengekspor laporan ke PDF & Excel', 'module' => 'reports'],
            'audit.view' => ['name' => 'Melihat catatan audit perusahaan', 'module' => 'audit'],

            Permission::PLATFORM_ACCESS_ALL_COMPANIES => [
                'name' => 'Akses lintas seluruh perusahaan (Super Admin Platform)',
                'module' => 'platform',
                'platform_only' => true,
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function moduleLabels(): array
    {
        return [
            'users' => 'Pengguna & Anggota Perusahaan',
            'roles' => 'Role & Permission',
            'organization' => 'Organisasi',
            'employees' => 'Karyawan',
            'projects' => 'Proyek',
            'tasks' => 'Task',
            'worklogs' => 'Worklog',
            'attendance' => 'Absensi & Jadwal',
            'leave' => 'Cuti & Izin',
            'overtime' => 'Lembur',
            'assessments' => 'Penilaian Kinerja',
            'dss' => 'Sistem Pendukung Keputusan (SAW)',
            'reports' => 'Laporan',
            'audit' => 'Audit Log',
        ];
    }

    /**
     * Daftar permission khusus level perusahaan (tanpa permission platform).
     *
     * @return list<string>
     */
    public static function companyPermissionCodes(): array
    {
        return array_keys(array_filter(
            self::permissions(),
            static fn (array $meta): bool => ! ($meta['platform_only'] ?? false),
        ));
    }

    /**
     * @return array<string, array{name: string, permissions: list<string>}>
     */
    public static function defaultRoles(): array
    {
        return [
            self::ROLE_SUPER_ADMIN => [
                'name' => 'Super Admin Platform',
                'permissions' => [
                    Permission::PLATFORM_ACCESS_ALL_COMPANIES,
                ],
            ],
            self::ROLE_COMPANY_ADMIN => [
                'name' => 'Admin Perusahaan',
                'permissions' => self::companyPermissionCodes(),
            ],
            self::ROLE_HRD => [
                'name' => 'HRD',
                'permissions' => [
                    'users.view',
                    'users.manage',
                    'roles.view',
                    'organization.view',
                    'organization.manage',
                    'employees.view',
                    'employees.manage',
                    'projects.view',
                    'tasks.view',
                    'attendance.view',
                    'attendance.record',
                    'attendance.manage_schedules',
                    'leave.approve',
                    'overtime.approve',
                    'assessments.view_all',
                    'assessments.templates.manage',
                    'assessments.periods.manage',
                    'assessments.approve',
                    'assessments.lock',
                    'assessments.view_ranking',
                    'assessments.calculate',
                    'reports.view',
                    'reports.export',
                    'audit.view',
                ],
            ],
            self::ROLE_SUPERVISOR => [
                'name' => 'Atasan / Supervisor',
                'permissions' => [
                    'organization.view',
                    'employees.view',
                    'projects.view',
                    'projects.manage',
                    'tasks.view',
                    'tasks.create',
                    'tasks.assign',
                    'tasks.manage',
                    'tasks.review',
                    'worklogs.create',
                    'attendance.view',
                    'leave.request',
                    'leave.approve',
                    'overtime.request',
                    'overtime.approve',
                    'assessments.view_own',
                    'assessments.view_all',
                    'assessments.evaluate',
                    'assessments.view_ranking',
                    'reports.view',
                ],
            ],
            self::ROLE_EMPLOYEE => [
                'name' => 'Karyawan',
                'permissions' => [
                    'organization.view',
                    'employees.view',
                    'projects.view',
                    'tasks.view',
                    'worklogs.create',
                    'attendance.view',
                    'leave.request',
                    'overtime.request',
                    'assessments.view_own',
                    'reports.view',
                ],
            ],
        ];
    }
}

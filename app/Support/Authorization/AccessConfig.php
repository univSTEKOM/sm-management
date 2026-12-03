<?php

namespace App\Support\Authorization;

use App\Domain\Shared\Enums\Role;

/**
 * Single source of the role permission matrix (Implementation Plan section 6,
 * PRD section 9). Permissions are static by decision TD-08: change them only
 * through reviewed code changes, never at runtime.
 *
 * Scope values:
 *  - all:         every record
 *  - cabang:      records of the user's own branch (Admin Cabang)
 *  - assigned:    schools/activities where the mentor is the responsible
 *                 mentor or the executing mentor of that activity
 *  - responsible: schools where the mentor is the active responsible mentor
 *  - akun_cabang: user accounts whose role is Admin Cabang (account management by Admin Pusat)
 *  - none:        denied
 *
 * Owner decisions 30 Nov 2026: Superadmin has `all` on every ability without exception. Mentors
 * READ every school, schedule, calendar entry and statistic (`sekolah.view`, `kegiatan.view`,
 * `sertifikat.view_status`, `dashboard.view`, `klasemen.view` = all) but WRITE only where they are
 * assigned (every write ability is `assigned` or `none`). Read-only, not configurable.
 *
 * A role missing from a row has scope `none`. Admin Sertifikat (owner decision 1 Dec 2026) appears
 * only on the certificate rows; every other ability is `none` for that role.
 */
final class AccessConfig
{
    public const ALL = 'all';

    public const CABANG = 'cabang';

    public const ASSIGNED = 'assigned';

    public const RESPONSIBLE = 'responsible';

    public const AKUN_CABANG = 'akun_cabang';

    public const NONE = 'none';

    /** @var array<string, array<string, string>> ability => [role => scope] */
    private const MATRIX = [
        // Sekolah & mentor
        // Mentor `all` is read-only (owner decision 30 Nov 2026, replaces assumption A-01).
        'sekolah.view' => ['superadmin' => self::ALL, 'admin_pusat' => self::ALL, 'admin_cabang' => self::CABANG, 'mentor' => self::ALL],
        'sekolah.create' => ['superadmin' => self::ALL, 'admin_pusat' => self::ALL, 'admin_cabang' => self::CABANG, 'mentor' => self::NONE],
        'sekolah.update' => ['superadmin' => self::ALL, 'admin_pusat' => self::ALL, 'admin_cabang' => self::CABANG, 'mentor' => self::NONE],
        'sekolah.correct_cabang' => ['superadmin' => self::ALL, 'admin_pusat' => self::NONE, 'admin_cabang' => self::NONE, 'mentor' => self::NONE],
        'sekolah.transfer' => ['superadmin' => self::ALL, 'admin_pusat' => self::NONE, 'admin_cabang' => self::NONE, 'mentor' => self::NONE],
        'sekolah.archive' => ['superadmin' => self::ALL, 'admin_pusat' => self::ALL, 'admin_cabang' => self::CABANG, 'mentor' => self::NONE],
        // Owner decision 26 Nov 2026: Superadmin and Admin Pusat may record MOU (upload PDF file).
        'sekolah.mou' => ['superadmin' => self::ALL, 'admin_pusat' => self::ALL, 'admin_cabang' => self::NONE, 'mentor' => self::NONE],
        'sekolah.kategori' => ['superadmin' => self::ALL, 'admin_pusat' => self::ALL, 'admin_cabang' => self::CABANG, 'mentor' => self::NONE],
        'narahubung.manage' => ['superadmin' => self::ALL, 'admin_pusat' => self::ALL, 'admin_cabang' => self::CABANG, 'mentor' => self::NONE],
        'narahubung.propose' => ['superadmin' => self::ALL, 'admin_pusat' => self::NONE, 'admin_cabang' => self::NONE, 'mentor' => self::ASSIGNED],
        'narahubung.decide' => ['superadmin' => self::ALL, 'admin_pusat' => self::ALL, 'admin_cabang' => self::CABANG, 'mentor' => self::NONE],
        // PRD 27.3 A-02 (asumsi): responsible mentor assignment by Admin Pusat.
        'penugasan.assign' => ['superadmin' => self::ALL, 'admin_pusat' => self::ALL, 'admin_cabang' => self::NONE, 'mentor' => self::NONE],
        'kegiatan.assign_pelaksana' => ['superadmin' => self::ALL, 'admin_pusat' => self::ALL, 'admin_cabang' => self::NONE, 'mentor' => self::NONE],
        'kontak_awal.record' => ['superadmin' => self::ALL, 'admin_pusat' => self::NONE, 'admin_cabang' => self::NONE, 'mentor' => self::ASSIGNED],

        // Jadwal, rangkaian, laporan
        // Owner decision 30 Nov 2026: a mentor reads every schedule, including other mentors' (read-only;
        // replaces the coordination view of PRD R-01). Notes and links stay under laporan.view_detail.
        'kegiatan.view' => ['superadmin' => self::ALL, 'admin_pusat' => self::ALL, 'admin_cabang' => self::CABANG, 'mentor' => self::ALL],
        // Owner decision 28 Nov 2026: Pelatihan Sekolah Mantap programmes. Admin Pusat manages them all,
        // the assigned mentor coordinates and reports progress.
        'program_mantap.view' => ['superadmin' => self::ALL, 'admin_pusat' => self::ALL, 'admin_cabang' => self::NONE, 'mentor' => self::ASSIGNED],
        'program_mantap.manage' => ['superadmin' => self::ALL, 'admin_pusat' => self::ALL, 'admin_cabang' => self::NONE, 'mentor' => self::NONE],
        'program_mantap.coordinate' => ['superadmin' => self::ALL, 'admin_pusat' => self::NONE, 'admin_cabang' => self::NONE, 'mentor' => self::ASSIGNED],

        // Owner decision 28 Nov 2026: only Admin Pusat (and Superadmin) sets, changes and removes official
        // schedules.
        'awal.create' => ['superadmin' => self::ALL, 'admin_pusat' => self::ALL, 'admin_cabang' => self::NONE, 'mentor' => self::NONE],
        'tl.create' => ['superadmin' => self::ALL, 'admin_pusat' => self::ALL, 'admin_cabang' => self::NONE, 'mentor' => self::NONE],
        'tl.create_after_last' => ['superadmin' => self::ALL, 'admin_pusat' => self::ALL, 'admin_cabang' => self::NONE, 'mentor' => self::NONE],
        'kegiatan.reschedule' => ['superadmin' => self::ALL, 'admin_pusat' => self::ALL, 'admin_cabang' => self::NONE, 'mentor' => self::NONE],
        'kegiatan.delete' => ['superadmin' => self::ALL, 'admin_pusat' => self::ALL, 'admin_cabang' => self::NONE, 'mentor' => self::NONE],
        'kegiatan.report' => ['superadmin' => self::ALL, 'admin_pusat' => self::NONE, 'admin_cabang' => self::NONE, 'mentor' => self::ASSIGNED],
        'kegiatan.admin_status' => ['superadmin' => self::ALL, 'admin_pusat' => self::ALL, 'admin_cabang' => self::NONE, 'mentor' => self::NONE],
        'laporan.view_detail' => ['superadmin' => self::ALL, 'admin_pusat' => self::ALL, 'admin_cabang' => self::CABANG, 'mentor' => self::ASSIGNED],
        'rangkaian.set_last' => ['superadmin' => self::ALL, 'admin_pusat' => self::ALL, 'admin_cabang' => self::NONE, 'mentor' => self::NONE],
        'rangkaian.reopen' => ['superadmin' => self::ALL, 'admin_pusat' => self::ALL, 'admin_cabang' => self::NONE, 'mentor' => self::NONE],

        // Sertifikat, insight, administrasi
        'sertifikat.view_status' => ['superadmin' => self::ALL, 'admin_pusat' => self::ALL, 'admin_cabang' => self::CABANG, 'mentor' => self::ALL],
        'sertifikat.open_link' => ['superadmin' => self::ALL, 'admin_pusat' => self::ALL, 'admin_cabang' => self::CABANG, 'mentor' => self::ASSIGNED, 'admin_sertifikat' => self::ALL],
        // Pengelolaan Sertifikat (owner decision 1 Dec 2026). Superadmin uploads and replaces the
        // attendance recap; Admin Sertifikat downloads it, sets the processing status and manages the
        // SPS links; Admin Pusat only monitors. `update_status` (2 Dec 2026): status changes are automatic;
        // the first recap download by a holder of this ability starts the processing. These override BR-CRT-03 (link by Admin Pusat) and,
        // for status and links, the "Superadmin all without exception" decision of 30 Nov 2026.
        'sertifikat.kelola' => ['superadmin' => self::ALL, 'admin_pusat' => self::ALL, 'admin_cabang' => self::NONE, 'mentor' => self::NONE, 'admin_sertifikat' => self::ALL],
        'sertifikat.rekap_upload' => ['superadmin' => self::ALL, 'admin_pusat' => self::NONE, 'admin_cabang' => self::NONE, 'mentor' => self::NONE, 'admin_sertifikat' => self::NONE],
        'sertifikat.rekap_download' => ['superadmin' => self::ALL, 'admin_pusat' => self::ALL, 'admin_cabang' => self::NONE, 'mentor' => self::NONE, 'admin_sertifikat' => self::ALL],
        'sertifikat.update_status' => ['superadmin' => self::NONE, 'admin_pusat' => self::NONE, 'admin_cabang' => self::NONE, 'mentor' => self::NONE, 'admin_sertifikat' => self::ALL],
        'sertifikat.manage_link' => ['superadmin' => self::NONE, 'admin_pusat' => self::NONE, 'admin_cabang' => self::NONE, 'mentor' => self::NONE, 'admin_sertifikat' => self::ALL],
        'sertifikat.riwayat' => ['superadmin' => self::ALL, 'admin_pusat' => self::NONE, 'admin_cabang' => self::NONE, 'mentor' => self::NONE, 'admin_sertifikat' => self::ALL],
        'dashboard.view' => ['superadmin' => self::ALL, 'admin_pusat' => self::ALL, 'admin_cabang' => self::CABANG, 'mentor' => self::ALL],
        'dashboard.branch_compare' => ['superadmin' => self::ALL, 'admin_pusat' => self::ALL, 'admin_cabang' => self::ALL, 'mentor' => self::NONE],
        'klasemen.view' => ['superadmin' => self::ALL, 'admin_pusat' => self::ALL, 'admin_cabang' => self::ALL, 'mentor' => self::ALL],
        // Owner decision 30 Nov 2026: Admin Pusat manages Admin Cabang accounts only, never Superadmin accounts.
        'users.manage' => ['superadmin' => self::ALL, 'admin_pusat' => self::AKUN_CABANG, 'admin_cabang' => self::NONE, 'mentor' => self::NONE],
        'roles.assign' => ['superadmin' => self::ALL, 'admin_pusat' => self::AKUN_CABANG, 'admin_cabang' => self::NONE, 'mentor' => self::NONE],
        'master.manage' => ['superadmin' => self::ALL, 'admin_pusat' => self::NONE, 'admin_cabang' => self::NONE, 'mentor' => self::NONE],
        'audit.view' => ['superadmin' => self::ALL, 'admin_pusat' => self::NONE, 'admin_cabang' => self::NONE, 'mentor' => self::NONE],
    ];

    public static function scope(string $ability, Role $role): string
    {
        return self::MATRIX[$ability][$role->value] ?? self::NONE;
    }

    /** @return list<string> */
    public static function abilities(): array
    {
        return array_keys(self::MATRIX);
    }

    public static function allows(string $ability, Role $role): bool
    {
        return self::scope($ability, $role) !== self::NONE;
    }
}

<?php

namespace App\Support\Navigation;

/** Sidebar menus that show a per-user "not yet reviewed" activity badge. */
enum MenuAktivitas: string
{
    /** Jadwal (Superadmin, Admin Pusat, Admin Cabang): new schedules in scope, made by someone else. */
    case Jadwal = 'jadwal';

    /** Kegiatan Saya (Mentor): new Sekolah Mantap sessions the mentor executes. */
    case KegiatanSaya = 'kegiatan_saya';

    /** Program Saya (Mentor): new programmes assigned to the mentor. */
    case ProgramSaya = 'program_saya';

    /** Sekolah (Mentor): new schools the mentor is made responsible for. */
    case SekolahMentor = 'sekolah_mentor';

    public function tooltip(): string
    {
        return match ($this) {
            self::Jadwal => 'Jadwal baru belum ditinjau',
            self::KegiatanSaya => 'Sesi baru belum ditinjau',
            self::ProgramSaya => 'Program baru belum ditinjau',
            self::SekolahMentor => 'Penugasan sekolah baru belum ditinjau',
        };
    }
}

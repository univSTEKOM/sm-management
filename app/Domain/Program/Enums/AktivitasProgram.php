<?php

namespace App\Domain\Program\Enums;

/** Kinds of entries in a programme's progress log. */
enum AktivitasProgram: string
{
    case ProgramDibuat = 'program_dibuat';
    case ProgramDiubah = 'program_diubah';
    case NarahubungDiperbarui = 'narahubung_diperbarui';
    case MenghubungiNarahubung = 'menghubungi_narahubung';
    case KoordinasiSelesai = 'koordinasi_selesai';
    case SekolahBelumBersedia = 'sekolah_belum_bersedia';
    case JadwalDitetapkan = 'jadwal_ditetapkan';
    case SesiBerlangsung = 'sesi_berlangsung';
    case SesiSelesai = 'sesi_selesai';
    case SesiDibatalkan = 'sesi_dibatalkan';
    case SesiBelumDimulai = 'sesi_belum_dimulai';
    case SeluruhSesiSelesai = 'seluruh_sesi_selesai';
    case Catatan = 'catatan';

    public function label(): string
    {
        return match ($this) {
            self::ProgramDibuat => 'Program dibuat',
            self::ProgramDiubah => 'Data program diubah',
            self::NarahubungDiperbarui => 'Narahubung diperbarui',
            self::MenghubungiNarahubung => 'Berhasil menghubungi narahubung',
            self::KoordinasiSelesai => 'Koordinasi dengan pihak sekolah selesai',
            self::SekolahBelumBersedia => 'Sekolah belum bersedia',
            self::JadwalDitetapkan => 'Jadwal resmi ditetapkan',
            self::SesiBerlangsung => 'Pelatihan sesi berlangsung',
            self::SesiSelesai => 'Pelatihan sesi selesai',
            self::SesiDibatalkan => 'Pelatihan sesi dibatalkan',
            self::SesiBelumDimulai => 'Status sesi dikembalikan ke belum dimulai',
            self::SeluruhSesiSelesai => 'Pelatihan seluruh sesi selesai',
            self::Catatan => 'Catatan lain',
        };
    }

    /** Whether the entry reports on one session. */
    public function untukSesi(): bool
    {
        return $this === self::SesiBerlangsung || $this === self::SesiSelesai;
    }

    /**
     * Activities a mentor records by hand. The others are written by the system when the
     * corresponding action happens.
     *
     * @return list<self>
     */
    public static function dicatatMentor(): array
    {
        return [self::MenghubungiNarahubung, self::SesiBerlangsung, self::SesiSelesai, self::Catatan];
    }
}

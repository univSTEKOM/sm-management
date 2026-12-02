<?php

namespace App\Domain\Program\Enums;

/** Kinds of entries in a programme's progress log. */
enum AktivitasProgram: string
{
    case ProgramDibuat = 'program_dibuat';
    case ProgramDiubah = 'program_diubah';
    case NarahubungDiperbarui = 'narahubung_diperbarui';
    case MenghubungiNarahubung = 'menghubungi_narahubung';
    case TidakBerhasilMenghubungi = 'tidak_berhasil_menghubungi';
    case KirimInformasiWa = 'kirim_informasi_wa';
    case PanggilanTelepon = 'panggilan_telepon';
    case KunjunganSekolah = 'kunjungan_sekolah';
    case FollowUp = 'follow_up';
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
            self::TidakBerhasilMenghubungi => 'Tidak berhasil menghubungi narahubung',
            self::KirimInformasiWa => 'Mengirimkan informasi program melalui WhatsApp',
            self::PanggilanTelepon => 'Melakukan panggilan telepon',
            self::KunjunganSekolah => 'Melakukan kunjungan ke sekolah',
            self::FollowUp => 'Melakukan follow-up',
            self::KoordinasiSelesai => 'Koordinasi dengan pihak sekolah selesai',
            self::SekolahBelumBersedia => 'Sekolah belum bersedia',
            self::JadwalDitetapkan => 'Jadwal resmi ditetapkan',
            self::SesiBerlangsung => 'Pelatihan sesi berlangsung',
            self::SesiSelesai => 'Pelatihan sesi selesai',
            self::SesiDibatalkan => 'Pelatihan sesi dibatalkan',
            self::SesiBelumDimulai => 'Status sesi dikembalikan ke belum dimulai',
            self::SeluruhSesiSelesai => 'Pelatihan seluruh sesi selesai',
            self::Catatan => 'Aktivitas lainnya',
        };
    }

    /** Whether the entry reports on one session. */
    public function untukSesi(): bool
    {
        return $this === self::SesiBerlangsung || $this === self::SesiSelesai;
    }

    /**
     * Activities a mentor records by hand. The others are written by the system when the
     * corresponding action happens. Session reports stay accepted for compatibility; the page
     * offers only the communication activities (sessions are reported in Kegiatan Saya).
     *
     * @return list<self>
     */
    public static function dicatatMentor(): array
    {
        return [...self::aktivitasMentor(), self::SesiBerlangsung, self::SesiSelesai];
    }

    /**
     * Track record of the mentor's communication and work (owner decision 2 Dec 2026): shown under
     * "Riwayat Aktivitas", never changes the programme status, never replaces the coordination result.
     *
     * @return list<self>
     */
    public static function aktivitasMentor(): array
    {
        return [
            self::MenghubungiNarahubung, self::TidakBerhasilMenghubungi, self::KirimInformasiWa,
            self::PanggilanTelepon, self::KunjunganSekolah, self::FollowUp, self::Catatan,
        ];
    }

    /** Log entries written by the coordination report. @return list<self> */
    public static function laporanKoordinasi(): array
    {
        return [self::KoordinasiSelesai, self::SekolahBelumBersedia];
    }
}

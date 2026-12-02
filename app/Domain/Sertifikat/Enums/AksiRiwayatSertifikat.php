<?php

namespace App\Domain\Sertifikat\Enums;

/** Entries of `sertifikat_riwayat` (append-only). */
enum AksiRiwayatSertifikat: string
{
    case RekapUnggah = 'rekap_unggah';
    case RekapGanti = 'rekap_ganti';
    case RekapUnduh = 'rekap_unduh';
    case Status = 'status';
    case LinkInput = 'link_input';
    case LinkGanti = 'link_ganti';

    public function label(): string
    {
        return match ($this) {
            self::RekapUnggah => 'Unggah rekap presensi',
            self::RekapGanti => 'Ganti file rekap presensi',
            self::RekapUnduh => 'Unduh rekap presensi',
            self::Status => 'Status sertifikat berubah',
            self::LinkInput => 'Input link SPS',
            self::LinkGanti => 'Ganti link SPS',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::RekapUnggah, self::LinkInput => 'success',
            self::RekapGanti, self::LinkGanti => 'warning',
            self::Status, self::RekapUnduh => 'info',
        };
    }
}

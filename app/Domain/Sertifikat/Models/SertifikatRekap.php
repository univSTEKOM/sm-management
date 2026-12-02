<?php

namespace App\Domain\Sertifikat\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One uploaded attendance recap file version (append-only). The newest version is the current
 * one; replaced files stay on the private disk for audit.
 *
 * @property int $id
 * @property int $sertifikat_id
 * @property int $versi
 * @property string $path
 * @property string $nama_asli
 * @property int|null $ukuran
 * @property int $diunggah_oleh
 * @property Carbon $created_at
 * @property-read Sertifikat $sertifikat
 * @property-read User $pengunggah
 */
class SertifikatRekap extends Model
{
    public const DISK = 'local';

    public const DIREKTORI = 'rekap-presensi';

    /** Allowed attendance recap formats (owner decision 1 Dec 2026). */
    public const EKSTENSI = ['pdf', 'xls', 'xlsx', 'csv'];

    public const MIME = [
        'application/pdf',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'text/csv',
        'text/plain',
        'application/csv',
    ];

    public const UPDATED_AT = null;

    protected $table = 'sertifikat_rekap';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    /** @return BelongsTo<Sertifikat, $this> */
    public function sertifikat(): BelongsTo
    {
        return $this->belongsTo(Sertifikat::class);
    }

    /** @return BelongsTo<User, $this> */
    public function pengunggah(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diunggah_oleh');
    }

    public function isTerkini(): bool
    {
        return ! self::query()
            ->where('sertifikat_id', $this->sertifikat_id)
            ->where('versi', '>', $this->versi)
            ->exists();
    }
}

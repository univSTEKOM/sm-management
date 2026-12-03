<?php

namespace App\Domain\Sertifikat\Models;

use App\Domain\Sertifikat\Enums\AksiRiwayatSertifikat;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Activity history of one certificate record (append-only): recap upload and replacement, status
 * changes, SPS link input and replacement, each with the user and the time.
 *
 * @property int $id
 * @property int $sertifikat_id
 * @property AksiRiwayatSertifikat $aksi
 * @property string|null $sebelum
 * @property string|null $sesudah
 * @property string|null $catatan
 * @property int $oleh
 * @property Carbon $created_at
 * @property-read User $pengguna
 */
class SertifikatRiwayat extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'sertifikat_riwayat';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'aksi' => AksiRiwayatSertifikat::class,
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function pengguna(): BelongsTo
    {
        return $this->belongsTo(User::class, 'oleh');
    }
}

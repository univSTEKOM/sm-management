<?php

namespace App\Domain\Program\Models;

use App\Domain\Jadwal\Models\Kegiatan;
use App\Domain\Program\Enums\AktivitasProgram;
use App\Domain\Program\Enums\StatusProgram;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Append-only progress log (enforced by a database trigger).
 *
 * @property int $id
 * @property int $program_id
 * @property AktivitasProgram $aktivitas
 * @property Carbon $tanggal_aktivitas
 * @property StatusProgram|null $status_sebelum
 * @property StatusProgram $status_sesudah
 * @property int|null $kegiatan_id
 * @property string|null $catatan
 * @property array<string, mixed>|null $data
 * @property int $oleh
 * @property Carbon $created_at
 */
class ProgramMantapLog extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'program_mantap_log';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'aktivitas' => AktivitasProgram::class,
            'tanggal_aktivitas' => 'date',
            'status_sebelum' => StatusProgram::class,
            'status_sesudah' => StatusProgram::class,
            'data' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Kegiatan, $this> */
    public function kegiatan(): BelongsTo
    {
        return $this->belongsTo(Kegiatan::class);
    }

    /** @return BelongsTo<User, $this> */
    public function penulis(): BelongsTo
    {
        return $this->belongsTo(User::class, 'oleh');
    }
}

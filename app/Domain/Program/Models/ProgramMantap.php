<?php

namespace App\Domain\Program\Models;

use App\Domain\Jadwal\Models\Kegiatan;
use App\Domain\Master\Models\KategoriPelatihan;
use App\Domain\Program\Enums\StatusProgram;
use App\Domain\Sekolah\Models\Sekolah;
use App\Domain\Shared\Enums\StatusKegiatan;
use App\Models\User;
use App\Support\Authorization\ScopeResolver;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One Pelatihan Sekolah Mantap programme: a school, the chosen class and the assigned mentor.
 * Columns are written only by domain actions (App\Domain\Program).
 *
 * @property int $id
 * @property int $sekolah_id
 * @property int $kategori_id
 * @property int $mentor_id
 * @property string|null $narahubung_nama
 * @property string|null $narahubung_wa
 * @property StatusProgram $status
 * @property int|null $jumlah_sesi
 * @property bool|null $bersedia
 * @property string|null $jadwal_diinginkan
 * @property string|null $waktu_diinginkan
 * @property int|null $jumlah_sesi_diusulkan
 * @property string|null $kebutuhan_teknis
 * @property Carbon|null $dikoordinasikan_at
 * @property int $created_by
 * @property int|null $sesi_selesai_count
 * @property-read Sekolah $sekolah
 * @property-read KategoriPelatihan $kategori
 * @property-read User $mentor
 */
class ProgramMantap extends Model
{
    protected $table = 'program_mantap';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => StatusProgram::class,
            'bersedia' => 'boolean',
            'dikoordinasikan_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Sekolah, $this> */
    public function sekolah(): BelongsTo
    {
        return $this->belongsTo(Sekolah::class);
    }

    /** @return BelongsTo<KategoriPelatihan, $this> */
    public function kategori(): BelongsTo
    {
        return $this->belongsTo(KategoriPelatihan::class, 'kategori_id');
    }

    /** @return BelongsTo<User, $this> */
    public function mentor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentor_id');
    }

    /** @return HasMany<Kegiatan, $this> */
    public function kegiatan(): HasMany
    {
        return $this->hasMany(Kegiatan::class, 'program_id')->orderBy('urutan');
    }

    /** @return HasMany<ProgramMantapLog, $this> */
    public function log(): HasMany
    {
        return $this->hasMany(ProgramMantapLog::class, 'program_id')->orderByDesc('id');
    }

    /** "x/y sesi selesai", y being the planned number. Null before the schedule is set. */
    public function progres(): ?string
    {
        if ($this->jumlah_sesi === null) {
            return null;
        }

        $selesai = $this->sesi_selesai_count ?? $this->kegiatan()->where('status', StatusKegiatan::Selesai->value)->count();

        return "{$selesai}/{$this->jumlah_sesi} sesi selesai";
    }

    public function kontakNama(): ?string
    {
        return $this->narahubung_nama ?? ($this->narahubung_wa === null ? $this->sekolah->narahubungUtama?->nama : null);
    }

    public function kontakWa(): ?string
    {
        return $this->narahubung_wa ?? ($this->narahubung_nama === null ? $this->sekolah->narahubungUtama?->nomor_wa : null);
    }

    #[Scope]
    protected function visibleTo(Builder $query, User $user, string $ability = 'program_mantap.view'): void
    {
        ScopeResolver::applyToProgramQuery($query, $user, $ability);
    }
}

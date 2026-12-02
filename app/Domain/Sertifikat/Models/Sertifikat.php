<?php

namespace App\Domain\Sertifikat\Models;

use App\Domain\Jadwal\Models\Kegiatan;
use App\Domain\Program\Enums\StatusProgram;
use App\Domain\Program\Models\ProgramMantap;
use App\Domain\Sekolah\Models\Sekolah;
use App\Domain\Sertifikat\Enums\AksiRiwayatSertifikat;
use App\Domain\Sertifikat\Enums\StatusProsesSertifikat;
use App\Domain\Shared\Enums\Role;
use App\Domain\Shared\Enums\StatusKegiatan;
use App\Domain\Shared\Enums\Tahap;
use App\Models\User;
use App\Support\Authorization\ScopeResolver;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * One certificate unit (FR-CRT-01, owner decision 1 Dec 2026): the Pelatihan Awal of a school
 * (tahap awal), one finished Program Sekolah Mantap (program_id), or the former follow-up series
 * of a school (tahap tindak_lanjut without programme). School, class, date and mentor are always
 * read from the related schedule and programme, never copied. Columns are written only by
 * ProgressRecalculator, SertifikatRegistry and the actions in App\Domain\Sertifikat\Actions.
 *
 * One attendance recap (replacements kept as versions) and one SPS link per record. The SPS of
 * Pelatihan Awal holds both the Beasiswa and the Pelatihan certificates (owner clarification
 * 2 Dec 2026); a programme issues the Pelatihan certificate only.
 *
 * @property int $id
 * @property int $sekolah_id
 * @property Tahap $tahap
 * @property int|null $program_id
 * @property int $kegiatan_acuan_id
 * @property StatusProsesSertifikat $status_proses
 * @property string|null $link
 * @property Carbon|null $tanggal_terbit
 * @property int|null $diinput_oleh
 * @property Carbon|null $diinput_at
 * @property int $version
 * @property Carbon|null $updated_at
 * @property-read Sekolah $sekolah
 * @property-read ProgramMantap|null $program
 * @property-read Kegiatan $kegiatanAcuan
 * @property-read SertifikatRekap|null $rekapTerkini
 * @property-read User|null $penginputLink
 */
class Sertifikat extends Model
{
    protected $table = 'sertifikat';

    protected $guarded = ['id'];

    protected $attributes = ['status_proses' => 'menunggu_rekap'];

    protected function casts(): array
    {
        return [
            'tahap' => Tahap::class,
            'status_proses' => StatusProsesSertifikat::class,
            'tanggal_terbit' => 'date',
            'diinput_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Sekolah, $this> */
    public function sekolah(): BelongsTo
    {
        return $this->belongsTo(Sekolah::class);
    }

    /** @return BelongsTo<ProgramMantap, $this> */
    public function program(): BelongsTo
    {
        return $this->belongsTo(ProgramMantap::class, 'program_id');
    }

    /** @return BelongsTo<Kegiatan, $this> */
    public function kegiatanAcuan(): BelongsTo
    {
        return $this->belongsTo(Kegiatan::class, 'kegiatan_acuan_id');
    }

    /** @return BelongsTo<User, $this> */
    public function penginputLink(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diinput_oleh');
    }

    /** @return HasMany<SertifikatRekap, $this> */
    public function rekap(): HasMany
    {
        return $this->hasMany(SertifikatRekap::class)->orderByDesc('versi');
    }

    /** @return HasOne<SertifikatRekap, $this> */
    public function rekapTerkini(): HasOne
    {
        return $this->hasOne(SertifikatRekap::class)->ofMany('versi', 'max');
    }

    /** @return HasMany<SertifikatRiwayat, $this> */
    public function riwayat(): HasMany
    {
        // Chronological: oldest first (owner decision 2 Dec 2026).
        return $this->hasMany(SertifikatRiwayat::class)->orderBy('id');
    }

    #[Scope]
    protected function visibleTo(Builder $query, User $user, string $ability = 'sertifikat.kelola'): void
    {
        ScopeResolver::applyToSertifikatQuery($query, $user, $ability);
    }

    /**
     * Records whose training is finished right now, read from the schedule itself (owner decision
     * 2 Dec 2026): Pelatihan Awal follows its schedule status (set automatically by the scheduler
     * from date and time, or by Admin Pusat), a programme follows its status, the series record
     * follows the finished series. A record whose training is reverted is hidden, never deleted,
     * so its recap and history stay and return when the training is finished again.
     */
    #[Scope]
    protected function pelatihanSelesai(Builder $query): void
    {
        self::batasiPelatihanSelesai($query);
    }

    /** @param  Builder<covariant Model>  $query */
    public static function batasiPelatihanSelesai(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q
            ->where(fn (Builder $awal) => $awal->where('sertifikat.tahap', Tahap::Awal->value)
                ->whereHas('kegiatanAcuan', fn (Builder $k) => $k->where('status', StatusKegiatan::Selesai->value)))
            ->orWhere(fn (Builder $program) => $program->whereNotNull('sertifikat.program_id')
                ->whereHas('program', fn (Builder $p) => $p->where('status', StatusProgram::Selesai->value)))
            ->orWhere(fn (Builder $rangkaian) => $rangkaian->where('sertifikat.tahap', Tahap::TindakLanjut->value)
                ->whereNull('sertifikat.program_id')
                ->whereHas('sekolah', fn (Builder $s) => $s->whereNotNull('tl_selesai_at'))));
    }

    /** PRD 15.4: available once Admin Sertifikat marked it "Sertifikat Tersedia". */
    public function isTersedia(): bool
    {
        return $this->status_proses === StatusProsesSertifikat::Tersedia;
    }

    public function isPelatihanAwal(): bool
    {
        return $this->tahap === Tahap::Awal;
    }

    /** Certificates inside the one SPS link of this record. */
    public function jenisDiterbitkan(): string
    {
        return $this->isPelatihanAwal()
            ? 'Sertifikat Beasiswa dan Sertifikat Pelatihan (satu SPS)'
            : 'Sertifikat Pelatihan';
    }

    /** First download of the recap by an Admin Sertifikat (who and when), read from the history. */
    public function unduhanPertamaAdminSertifikat(): ?SertifikatRiwayat
    {
        /** @var SertifikatRiwayat|null */
        return $this->riwayat()
            ->where('aksi', AksiRiwayatSertifikat::RekapUnduh->value)
            ->whereHas('pengguna', fn (Builder $q) => $q->where('role', Role::AdminSertifikat->value))
            ->with('pengguna')
            ->first();
    }

    /**
     * The recap was replaced after processing started and no Admin Sertifikat downloaded the new
     * version yet: a document change to review (owner decision 2 Dec 2026).
     */
    public function rekapPerluDitinjau(): bool
    {
        if (! in_array($this->status_proses, [StatusProsesSertifikat::Diproses, StatusProsesSertifikat::Tersedia], true)) {
            return false;
        }

        $penggantian = $this->riwayat()->reorder()->where('aksi', AksiRiwayatSertifikat::RekapGanti->value)->max('id');

        if ($penggantian === null) {
            return false;
        }

        return ! $this->riwayat()
            ->where('aksi', AksiRiwayatSertifikat::RekapUnduh->value)
            ->where('id', '>', $penggantian)
            ->whereHas('pengguna', fn (Builder $q) => $q->where('role', Role::AdminSertifikat->value))
            ->exists();
    }

    public function hasLink(): bool
    {
        return filled($this->link);
    }

    public function kelasLabel(): string
    {
        return match (true) {
            $this->isPelatihanAwal() => 'Pelatihan Awal (semua kelas)',
            $this->program_id !== null => (string) ($this->program?->kategori?->getAttribute('nama') ?? 'Program Sekolah Mantap'),
            default => 'Pelatihan Sekolah Mantap (rangkaian)',
        };
    }

    /**
     * Programme: its assigned mentor. Pelatihan Awal: the executing mentor when one was named,
     * otherwise every active mentor serves it (owner decision 1 Dec 2026).
     */
    public function mentorLabel(): string
    {
        if ($this->program_id !== null) {
            return (string) ($this->program->mentor->name ?? '-');
        }

        $pelaksana = $this->kegiatanAcuan->mentorPelaksana?->name;

        return $pelaksana ?? ($this->isPelatihanAwal() ? 'Semua mentor' : '-');
    }
}

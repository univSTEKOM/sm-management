<?php

namespace App\Domain\Jadwal\Models;

use App\Domain\Master\Models\JenisKegiatan;
use App\Domain\Master\Models\MetodeKegiatan;
use App\Domain\Program\Models\ProgramMantap;
use App\Domain\Sekolah\Models\Sekolah;
use App\Domain\Shared\Enums\StatusKegiatan;
use App\Domain\Shared\Enums\Tahap;
use App\Models\User;
use App\Support\Authorization\ScopeResolver;
use Database\Factories\KegiatanFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Columns are written only by domain actions (App\Domain\Jadwal\Actions).
 */
/**
 * @property int $id
 * @property int $sekolah_id
 * @property Tahap $tahap
 * @property int $urutan
 * @property string $nama_sesi
 * @property int $metode_id
 * @property Carbon $tanggal
 * @property string $waktu_mulai
 * @property string $waktu_selesai
 * @property Carbon|null $tanggal_hari2 second day of a 2-day initial training
 * @property string|null $waktu_mulai_hari2
 * @property string|null $waktu_selesai_hari2
 * @property string|null $lokasi
 * @property string|null $tautan_pertemuan
 * @property string|null $tautan_pendaftaran
 * @property string|null $tautan_presensi
 * @property string|null $tautan_zoom
 * @property int|null $mentor_pelaksana_id
 * @property int|null $program_id
 * @property-read ProgramMantap|null $program
 * @property StatusKegiatan $status
 * @property bool $is_sesi_terakhir
 * @property int $version
 * @property-read Sekolah $sekolah
 */
#[UseFactory(KegiatanFactory::class)]
class Kegiatan extends Model
{
    use HasFactory;

    protected $table = 'kegiatan';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'tahap' => Tahap::class,
            'status' => StatusKegiatan::class,
            'tanggal' => 'date',
            'tanggal_hari2' => 'date',
            'is_sesi_terakhir' => 'boolean',
            'pelaksana_ditunjuk_khusus' => 'boolean',
        ];
    }

    public function sekolah(): BelongsTo
    {
        return $this->belongsTo(Sekolah::class);
    }

    public function jenisKegiatan(): BelongsTo
    {
        return $this->belongsTo(JenisKegiatan::class);
    }

    /** @return BelongsTo<ProgramMantap, $this> */
    public function program(): BelongsTo
    {
        return $this->belongsTo(ProgramMantap::class, 'program_id');
    }

    /** @return BelongsTo<MetodeKegiatan, $this> */
    public function metode(): BelongsTo
    {
        return $this->belongsTo(MetodeKegiatan::class, 'metode_id');
    }

    /** @return BelongsTo<User, $this> */
    public function mentorPelaksana(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentor_pelaksana_id');
    }

    /** @return HasMany<KegiatanJadwalRiwayat, $this> */
    public function riwayatJadwal(): HasMany
    {
        return $this->hasMany(KegiatanJadwalRiwayat::class)->orderBy('versi');
    }

    #[Scope]
    protected function visibleTo(Builder $query, User $user, string $ability = 'kegiatan.view'): void
    {
        ScopeResolver::applyToKegiatanQuery($query, $user, $ability);
    }

    /** 1 or 2 (owner decision 2 Dec 2026: initial training lasts 1 or 2 days). */
    /** "Akuntan Bisnis · Sesi 2" for a class programme session, the plain name otherwise. */
    public function labelSesi(): string
    {
        $kelas = $this->program_id !== null ? $this->program?->kategori?->getAttribute('nama') : null;

        return $kelas !== null ? "{$kelas} · {$this->nama_sesi}" : (string) $this->nama_sesi;
    }

    public function jumlahHari(): int
    {
        return $this->tanggal_hari2 === null ? 1 : 2;
    }

    public function mulaiAt(): Carbon
    {
        return $this->tanggal->copy()->setTimeFromTimeString((string) $this->waktu_mulai);
    }

    /** End of the last day. */
    public function selesaiAt(): Carbon
    {
        return $this->tanggal_hari2 !== null
            ? $this->tanggal_hari2->copy()->setTimeFromTimeString((string) $this->waktu_selesai_hari2)
            : $this->tanggal->copy()->setTimeFromTimeString((string) $this->waktu_selesai);
    }

    public function tanggalTerakhir(): Carbon
    {
        return $this->tanggal_hari2 ?? $this->tanggal;
    }

    /**
     * Days of the activity for display: date, start and end ("08.00"), in order.
     *
     * @return list<array{tanggal: Carbon, mulai: string, selesai: string}>
     */
    public function hari(): array
    {
        $jam = fn (?string $waktu) => str_replace(':', '.', substr((string) $waktu, 0, 5));
        $hari = [['tanggal' => $this->tanggal, 'mulai' => $jam($this->waktu_mulai), 'selesai' => $jam($this->waktu_selesai)]];

        if ($this->tanggal_hari2 !== null) {
            $hari[] = ['tanggal' => $this->tanggal_hari2, 'mulai' => $jam($this->waktu_mulai_hari2), 'selesai' => $jam($this->waktu_selesai_hari2)];
        }

        return $hari;
    }

    /** "Senin, 7 Des 2026 · 08.00–15.00 WIB" or both days joined with " & ". */
    public function ringkasanJadwal(string $format = 'l, j M Y'): string
    {
        return collect($this->hari())
            ->map(fn (array $h) => $h['tanggal']->translatedFormat($format).' · '.$h['mulai'].'–'.$h['selesai'].' WIB')
            ->implode(' & ');
    }
}

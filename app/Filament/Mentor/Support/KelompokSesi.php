<?php

namespace App\Filament\Mentor\Support;

use App\Domain\Jadwal\Models\Kegiatan;
use App\Domain\Program\Enums\StatusProgram;
use App\Domain\Program\Models\ProgramMantap;
use App\Domain\Sekolah\Models\Sekolah;
use App\Domain\Shared\Enums\StatusKegiatan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * One entry of the mentor agenda (Kegiatan Saya redesign, owner decision 2 Dec 2026): all sessions
 * of one Program Sekolah Mantap, grouped by `kegiatan.program_id` (never by school name). Sessions
 * of an older follow-up series without a programme are grouped per school.
 */
final class KelompokSesi
{
    /** @param  Collection<int, Kegiatan>  $sesi  every session of the group the mentor may report, by date */
    private function __construct(
        public readonly string $key,
        public readonly Sekolah $sekolah,
        public readonly ?ProgramMantap $program,
        public readonly Collection $sesi,
    ) {}

    /**
     * @param  Collection<int, Kegiatan>  $sesi
     * @return Collection<int, self>
     */
    public static function dari(Collection $sesi): Collection
    {
        return $sesi
            ->groupBy(fn (Kegiatan $k) => $k->program_id !== null ? "program-{$k->program_id}" : "rangkaian-{$k->sekolah_id}")
            ->map(function (Collection $items, string $key) {
                /** @var Kegiatan $pertama */
                $pertama = $items->first();

                return new self(
                    $key,
                    $pertama->sekolah,
                    $pertama->program,
                    $items->sortBy(fn (Kegiatan $k) => [$k->tanggal->toDateString(), $k->waktu_mulai, $k->urutan])->values(),
                );
            })
            ->values();
    }

    public function judul(): string
    {
        return $this->program !== null
            ? 'Program Sekolah Mantap · '.$this->program->kategori->nama
            : 'Rangkaian Tindak Lanjut';
    }

    /** @return Collection<int, Kegiatan> sessions that still count (cancelled ones excluded) */
    public function sesiAktif(): Collection
    {
        return $this->sesi->reject(fn (Kegiatan $k) => $k->status === StatusKegiatan::Dibatalkan)->values();
    }

    public function jumlahSelesai(): int
    {
        return $this->sesi->where('status', StatusKegiatan::Selesai)->count();
    }

    /** Planned number of sessions of the programme; for a series, the scheduled sessions. */
    public function jumlahTotal(): int
    {
        return max($this->program->jumlah_sesi ?? 0, $this->sesiAktif()->count());
    }

    public function adaSesiTerbuka(): bool
    {
        return $this->sesi->contains(fn (Kegiatan $k) => $k->status->isOpen());
    }

    /** Next session: the first open one from today on, by date and time. */
    public function berikutnya(): ?Kegiatan
    {
        return $this->sesi->first(fn (Kegiatan $k) => $k->status->isOpen() && $k->tanggal->gte(today()));
    }

    public function tanggalMulai(): ?Carbon
    {
        return $this->sesiAktif()->first()?->tanggal;
    }

    public function tanggalAkhir(): ?Carbon
    {
        return $this->sesiAktif()->last()?->tanggal;
    }

    /** "7–11 Desember 2026", "28 Nov – 3 Des 2026" or one date. */
    public function rentangTanggal(): string
    {
        $mulai = $this->tanggalMulai();
        $akhir = $this->tanggalAkhir();

        return match (true) {
            $mulai === null || $akhir === null => '-',
            $mulai->isSameDay($akhir) => $mulai->translatedFormat('d F Y'),
            $mulai->isSameMonth($akhir) => $mulai->translatedFormat('j').'–'.$akhir->translatedFormat('j F Y'),
            $mulai->isSameYear($akhir) => $mulai->translatedFormat('j M').' – '.$akhir->translatedFormat('j M Y'),
            default => $mulai->translatedFormat('j M Y').' – '.$akhir->translatedFormat('j M Y'),
        };
    }

    public function statusLabel(): string
    {
        return $this->program?->status->label() ?? ($this->adaSesiTerbuka() ? 'Berjalan' : 'Selesai');
    }

    public function statusColor(): string
    {
        return $this->program?->status->color() ?? ($this->adaSesiTerbuka() ? 'warning' : 'success');
    }

    public function selesaiSemua(): bool
    {
        return $this->program !== null
            ? $this->program->status === StatusProgram::Selesai
            : ! $this->adaSesiTerbuka();
    }
}

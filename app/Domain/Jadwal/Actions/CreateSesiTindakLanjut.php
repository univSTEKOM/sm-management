<?php

namespace App\Domain\Jadwal\Actions;

use App\Domain\Jadwal\Events\JadwalDibuat;
use App\Domain\Jadwal\Models\Kegiatan;
use App\Domain\Jadwal\Support\KegiatanRules;
use App\Domain\Master\Models\MetodeKegiatan;
use App\Domain\Program\Models\ProgramMantap;
use App\Domain\Sekolah\Models\Sekolah;
use App\Domain\Shared\Enums\PosisiTahap;
use App\Domain\Shared\Enums\StatusKegiatan;
use App\Domain\Shared\Enums\Tahap;
use App\Domain\Shared\Exceptions\DomainRuleViolation;
use App\Models\User;
use App\Support\Audit\AuditWriter;
use App\Support\Progress\ProgressRecalculator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Adds a follow-up session (FR-JTL-01..03, FR-JTL-06, BR-TL-01..05, BR-TL-10, BR-ACT-12).
 * No limit on the number of sessions and no check on the online/offline mix (BR-TL-02). Location and
 * links are optional (owner decision 28 Nov 2026, replacing BR-ACT-10 for follow-up sessions).
 * Sessions of a programme are executed by the programme mentor unless an admin designates another.
 */
final class CreateSesiTindakLanjut
{
    /**
     * @param  array<string, mixed>  $input  tanggal, waktu_mulai, waktu_selesai, jenis_kegiatan_id, metode_id,
     *                                       [lokasi], [tautan_pertemuan], [tautan_pendaftaran], [tautan_presensi],
     *                                       [tautan_zoom], [nama_sesi], [mentor_pelaksana_id], [keterangan]
     */
    public function handle(User $actor, Sekolah $sekolah, array $input, ?ProgramMantap $program = null): Kegiatan
    {
        Gate::forUser($actor)->authorize('createTl', $sekolah);

        if ($program !== null && (int) $program->sekolah_id !== (int) $sekolah->id) {
            throw DomainRuleViolation::withMessage('Program tidak sesuai dengan sekolah.');
        }

        $data = KegiatanRules::validate($input, [
            'metode_id' => ['required', 'integer', 'exists:metode_kegiatan,id'],
            'lokasi' => ['nullable', 'string', 'max:1000'],
            'tautan_pertemuan' => ['nullable', 'url:http,https', 'max:1000'],
            'tautan_pendaftaran' => ['nullable', 'url:http,https', 'max:1000'],
            'tautan_presensi' => ['nullable', 'url:http,https', 'max:1000'],
            'tautan_zoom' => ['nullable', 'url:http,https', 'max:1000'],
            'nama_sesi' => ['nullable', 'string', 'max:150'],
        ]);

        $metode = MetodeKegiatan::query()->where('aktif', true)->find($data['metode_id']);

        if ($metode === null) {
            throw DomainRuleViolation::withMessage('Pilih metode yang aktif.', 'metode_id');
        }

        $requested = filled($data['mentor_pelaksana_id'] ?? null) ? (int) $data['mentor_pelaksana_id'] : null;

        $kegiatan = DB::transaction(function () use ($actor, $sekolah, $data, $metode, $requested, $program) {
            /** @var Sekolah $locked */
            $locked = Sekolah::query()->whereKey($sekolah->getKey())->lockForUpdate()->firstOrFail();

            // BR-TL-05 / AC-JTL-01: only after the initial training is Selesai.
            if (! $locked->kegiatan()->where('tahap', Tahap::Awal->value)->where('status', StatusKegiatan::Selesai->value)->exists()) {
                throw DomainRuleViolation::withMessage('Sesi tindak lanjut hanya dapat dibuat setelah pelatihan awal selesai.');
            }

            // A closed former series does not block the sessions of a class programme (each class is independent).
            if ($program === null && $locked->posisi_tahap === PosisiTahap::SelesaiProgram) {
                throw DomainRuleViolation::withMessage('Rangkaian tindak lanjut sudah selesai. Admin Pusat perlu membukanya kembali sebelum menambah sesi.');
            }

            // BR-TL-10 / AC-JTL-13: a last session that is not cancelled closes the list to mentors.
            // A cancelled last session no longer counts (BR-TL-12).
            $sesiTerakhirBerlaku = $program === null && $locked->kegiatan()
                ->where('tahap', Tahap::TindakLanjut->value)
                ->whereNull('program_id')
                ->where('is_sesi_terakhir', true)
                ->where('status', '<>', StatusKegiatan::Dibatalkan->value)
                ->exists();

            if ($sesiTerakhirBerlaku) {
                Gate::forUser($actor)->authorize('createTlAfterLast', $locked);
            }

            [$pelaksanaId, $khusus] = $program === null
                ? KegiatanRules::resolveExecutor($actor, $locked, $requested)
                : KegiatanRules::resolveProgramExecutor($actor, $locked, $program, $requested);

            // AC-JTL-02: next number is the largest plus one (cancelled sessions keep theirs). The
            // number is unique per school; the default name counts within the class programme so
            // each class has its own "Sesi 1, 2, ..." (owner clarification 2 Dec 2026).
            $urutan = (int) $locked->kegiatan()->where('tahap', Tahap::TindakLanjut->value)->max('urutan') + 1;
            $nomorSesi = $program === null ? $urutan : Kegiatan::query()->where('program_id', $program->id)->count() + 1;

            $kegiatan = Kegiatan::create([
                'sekolah_id' => $locked->id,
                'program_id' => $program?->id,
                'tahap' => Tahap::TindakLanjut,
                'urutan' => $urutan,
                'nama_sesi' => filled($data['nama_sesi'] ?? null) ? trim((string) $data['nama_sesi']) : 'Sesi '.$nomorSesi,
                'jenis_kegiatan_id' => $data['jenis_kegiatan_id'],
                'metode_id' => $metode->id,
                'tanggal' => $data['tanggal'],
                'waktu_mulai' => $data['waktu_mulai'],
                'waktu_selesai' => $data['waktu_selesai'],
                'lokasi' => $metode->butuh_lokasi && filled($data['lokasi'] ?? null) ? trim((string) $data['lokasi']) : null,
                'tautan_pertemuan' => $metode->butuh_tautan && filled($data['tautan_pertemuan'] ?? null) ? trim((string) $data['tautan_pertemuan']) : null,
                'tautan_pendaftaran' => filled($data['tautan_pendaftaran'] ?? null) ? trim((string) $data['tautan_pendaftaran']) : null,
                'tautan_presensi' => filled($data['tautan_presensi'] ?? null) ? trim((string) $data['tautan_presensi']) : null,
                'tautan_zoom' => filled($data['tautan_zoom'] ?? null) ? trim((string) $data['tautan_zoom']) : null,
                'mentor_pelaksana_id' => $pelaksanaId,
                'pelaksana_ditunjuk_khusus' => $khusus,
                'keterangan' => filled($data['keterangan'] ?? null) ? trim((string) $data['keterangan']) : null,
                'status' => StatusKegiatan::BelumDimulai,
                'created_by' => $actor->id,
            ]);

            // The first session moves the school from "Mitra – Belum Tindak Lanjut" to "Mitra – Tindak Lanjut" (PRD 15.3).
            ProgressRecalculator::forSekolah($locked);

            AuditWriter::record('kegiatan.create', $actor, $kegiatan, null, null, [
                'sekolah_id' => $locked->id,
                'tahap' => Tahap::TindakLanjut->value,
                'urutan' => $urutan,
                'nama_sesi' => $kegiatan->nama_sesi,
                'metode_id' => $metode->id,
                'tanggal' => $kegiatan->tanggal->toDateString(),
                'mentor_pelaksana_id' => $pelaksanaId,
            ]);

            // Hydrate database defaults (version, flags) so callers can pass the version on.
            return $kegiatan->refresh();
        });

        DB::afterCommit(fn () => JadwalDibuat::dispatch($kegiatan->id, $actor->id));

        return $kegiatan;
    }
}

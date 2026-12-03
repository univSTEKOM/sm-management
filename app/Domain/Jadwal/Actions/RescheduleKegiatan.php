<?php

namespace App\Domain\Jadwal\Actions;

use App\Domain\Jadwal\Events\JadwalDiubah;
use App\Domain\Jadwal\Models\Kegiatan;
use App\Domain\Jadwal\Models\KegiatanJadwalRiwayat;
use App\Domain\Jadwal\Support\KegiatanRules;
use App\Domain\Master\Models\MetodeKegiatan;
use App\Domain\Shared\Enums\Tahap;
use App\Domain\Shared\Exceptions\DomainRuleViolation;
use App\Models\User;
use App\Support\Audit\AuditWriter;
use App\Support\Concurrency\OptimisticLock;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Changes the schedule of an activity (BR-ACT-05..08, BR-ACT-11, AC-JTL-08).
 * Only Superadmin and Admin Pusat reach this action (owner decision 28 Nov 2026).
 */
final class RescheduleKegiatan
{
    private const FIELDS = ['tanggal', 'waktu_mulai', 'waktu_selesai', 'lokasi', 'tautan_pertemuan', 'metode_id'];

    /**
     * @param  array<string, mixed>  $input
     */
    public function handle(User $actor, Kegiatan $kegiatan, array $input, string $alasan, ?int $expectedVersion = null): Kegiatan
    {
        Gate::forUser($actor)->authorize('reschedule', $kegiatan);

        $changes = Arr::only($input, self::FIELDS);

        if (trim($alasan) === '') {
            throw DomainRuleViolation::withMessage('Alasan perubahan jadwal wajib diisi.', 'alasan');
        }

        Validator::make($changes, [
            'tanggal' => ['sometimes', 'date'],
            'waktu_mulai' => ['sometimes', 'date_format:H:i'],
            'waktu_selesai' => ['sometimes', 'date_format:H:i'],
            'lokasi' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'tautan_pertemuan' => ['sometimes', 'nullable', 'url:http,https', 'max:1000'],
            'metode_id' => ['sometimes', 'integer', Rule::exists('metode_kegiatan', 'id')
                ->where(fn ($q) => $q->where('aktif', true)->orWhere('id', $kegiatan->metode_id))],
        ])->validate();

        $updated = DB::transaction(function () use ($actor, $kegiatan, $changes, $alasan, $expectedVersion, $input) {
            /** @var Kegiatan $locked */
            $locked = Kegiatan::query()->whereKey($kegiatan->getKey())->lockForUpdate()->firstOrFail();

            OptimisticLock::check($locked, $expectedVersion);

            // The activity may have changed between authorization and lock.
            Gate::forUser($actor)->authorize('reschedule', $locked);

            if ($locked->tahap === Tahap::Awal && array_key_exists('metode_id', $changes)) {
                // FR-JDA-03: initial training is always offline at the central campus.
                unset($changes['metode_id']);
            }

            // Owner decision 2 Dec 2026: the initial training may be set to 1 or 2 days here too.
            if ($locked->tahap === Tahap::Awal && (array_key_exists('lama_hari', $input) || array_key_exists('tanggal_hari2', $input))) {
                $changes += KegiatanRules::hariKedua($input, (string) ($changes['tanggal'] ?? $locked->tanggal->toDateString()));
            }

            $before = $this->snapshot($locked);
            $locked->fill($changes);
            $this->assertConsistent($locked);

            if ($this->snapshot($locked) === $before) {
                throw DomainRuleViolation::withMessage('Tidak ada perubahan jadwal.');
            }

            OptimisticLock::bump($locked);
            $locked->save();

            $after = $this->snapshot($locked);

            KegiatanJadwalRiwayat::create([
                'kegiatan_id' => $locked->id,
                'versi' => (int) KegiatanJadwalRiwayat::where('kegiatan_id', $locked->id)->max('versi') + 1,
                'sebelum' => $before,
                'sesudah' => $after,
                'alasan' => trim($alasan),
                'diubah_oleh' => $actor->id,
            ]);

            AuditWriter::record('kegiatan.reschedule', $actor, $locked, null, $before, $after + ['alasan' => trim($alasan)]);

            return $locked;
        });

        JadwalDiubah::dispatch($updated, $actor);

        return $updated;
    }

    private function assertConsistent(Kegiatan $kegiatan): void
    {
        if (substr((string) $kegiatan->waktu_selesai, 0, 5) <= substr((string) $kegiatan->waktu_mulai, 0, 5)) {
            throw DomainRuleViolation::withMessage('Waktu selesai harus setelah waktu mulai.', 'waktu_selesai');
        }

        // Moving day 1 must not pass a kept day 2.
        if ($kegiatan->tanggal_hari2 !== null && ! $kegiatan->tanggal_hari2->gt($kegiatan->tanggal)) {
            throw DomainRuleViolation::withMessage('Tanggal hari ke-2 harus setelah hari ke-1.', 'tanggal_hari2');
        }

        // Follow-up sessions may be scheduled before location and links are known.
        if ($kegiatan->tahap === Tahap::Awal) {
            KegiatanRules::assertMethodFields(MetodeKegiatan::findOrFail($kegiatan->metode_id), $kegiatan->lokasi, $kegiatan->tautan_pertemuan);
        }
    }

    /** @return array<string, mixed> */
    private function snapshot(Kegiatan $kegiatan): array
    {
        return [
            'tanggal' => $kegiatan->tanggal->toDateString(),
            'waktu_mulai' => substr((string) $kegiatan->waktu_mulai, 0, 5),
            'waktu_selesai' => substr((string) $kegiatan->waktu_selesai, 0, 5),
            'lokasi' => $kegiatan->lokasi,
            'tautan_pertemuan' => $kegiatan->tautan_pertemuan,
            'metode_id' => (int) $kegiatan->metode_id,
        ] + ($kegiatan->tahap === Tahap::Awal ? [
            'tanggal_hari2' => $kegiatan->tanggal_hari2?->toDateString(),
            'waktu_mulai_hari2' => $kegiatan->waktu_mulai_hari2 === null ? null : substr((string) $kegiatan->waktu_mulai_hari2, 0, 5),
            'waktu_selesai_hari2' => $kegiatan->waktu_selesai_hari2 === null ? null : substr((string) $kegiatan->waktu_selesai_hari2, 0, 5),
        ] : []);
    }
}

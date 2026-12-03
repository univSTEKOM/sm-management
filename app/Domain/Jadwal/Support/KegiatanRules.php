<?php

namespace App\Domain\Jadwal\Support;

use App\Domain\Master\Models\JenisKegiatan;
use App\Domain\Master\Models\MetodeKegiatan;
use App\Domain\Program\Models\ProgramMantap;
use App\Domain\Sekolah\Models\Sekolah;
use App\Domain\Shared\Exceptions\DomainRuleViolation;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Validation shared by the actions that create or change an activity (BR-ACT-10, AC-JDA-05). */
final class KegiatanRules
{
    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    public static function validate(array $input, array $extra = []): array
    {
        // The kind is hidden from the forms (owner decision 2 Dec 2026): default to "Pelatihan".
        if (blank($input['jenis_kegiatan_id'] ?? null)) {
            $input['jenis_kegiatan_id'] = JenisKegiatan::bawaanId();
        }

        return Validator::make($input, [
            'tanggal' => ['required', 'date'],
            'waktu_mulai' => ['required', 'date_format:H:i'],
            'waktu_selesai' => ['required', 'date_format:H:i', 'after:waktu_mulai'],
            'jenis_kegiatan_id' => ['required', 'integer', Rule::exists('jenis_kegiatan', 'id')->where('aktif', true)],
            'keterangan' => ['nullable', 'string', 'max:2000'],
            'mentor_pelaksana_id' => ['nullable', 'integer'],
        ] + $extra, [
            'waktu_selesai.after' => 'Waktu selesai harus setelah waktu mulai.',
            'required' => ':attribute wajib diisi.',
        ], [
            'tanggal' => 'Tanggal',
            'waktu_mulai' => 'Waktu mulai',
            'waktu_selesai' => 'Waktu selesai',
            'jenis_kegiatan_id' => 'Jenis kegiatan',
            'metode_id' => 'Metode',
            'nama_sesi' => 'Nama sesi',
        ])->validate();
    }

    /**
     * Second day of an initial training (owner decision 2 Dec 2026). `lama_hari` 1 or 2; when 2 the
     * day-2 date (after day 1) and its own hours are required. Without `lama_hari` the training is
     * one day, unless a day-2 date is given.
     *
     * @param  array<string, mixed>  $input
     * @return array{tanggal_hari2: string|null, waktu_mulai_hari2: string|null, waktu_selesai_hari2: string|null}
     */
    public static function hariKedua(array $input, string $tanggal): array
    {
        $lama = (int) ($input['lama_hari'] ?? (filled($input['tanggal_hari2'] ?? null) ? 2 : 1));

        if ($lama !== 2) {
            return ['tanggal_hari2' => null, 'waktu_mulai_hari2' => null, 'waktu_selesai_hari2' => null];
        }

        $data = Validator::make($input + ['tanggal_hari1' => $tanggal], [
            'tanggal_hari2' => ['required', 'date', 'after:tanggal_hari1'],
            'waktu_mulai_hari2' => ['required', 'date_format:H:i'],
            'waktu_selesai_hari2' => ['required', 'date_format:H:i', 'after:waktu_mulai_hari2'],
        ], [
            'required' => ':attribute wajib diisi.',
            'tanggal_hari2.after' => 'Tanggal hari ke-2 harus setelah hari ke-1.',
            'waktu_selesai_hari2.after' => 'Waktu selesai hari ke-2 harus setelah waktu mulai.',
        ], [
            'tanggal_hari2' => 'Tanggal hari ke-2',
            'waktu_mulai_hari2' => 'Waktu mulai hari ke-2',
            'waktu_selesai_hari2' => 'Waktu selesai hari ke-2',
        ])->validate();

        return [
            'tanggal_hari2' => Carbon::parse($data['tanggal_hari2'])->toDateString(),
            'waktu_mulai_hari2' => $data['waktu_mulai_hari2'],
            'waktu_selesai_hari2' => $data['waktu_selesai_hari2'],
        ];
    }

    /** BR-ACT-10 (initial training only): offline needs a location, online needs a meeting link. */
    public static function assertMethodFields(MetodeKegiatan $metode, ?string $lokasi, ?string $tautan): void
    {
        if ($metode->butuh_lokasi && blank($lokasi)) {
            throw DomainRuleViolation::withMessage('Lokasi wajib diisi untuk kegiatan offline.', 'lokasi');
        }

        if ($metode->butuh_tautan && blank($tautan)) {
            throw DomainRuleViolation::withMessage('Tautan pertemuan wajib diisi untuk kegiatan online.', 'tautan_pertemuan');
        }
    }

    public static function activeMentor(int $id): User
    {
        $mentor = User::query()->whereKey($id)->where('role', 'mentor')->where('aktif', true)->first();

        if ($mentor === null) {
            throw DomainRuleViolation::withMessage('Pilih mentor pelaksana yang aktif.', 'mentor_pelaksana_id');
        }

        return $mentor;
    }

    /**
     * Executor of a programme session: the programme mentor unless an admin designates another.
     *
     * @return array{0: int, 1: bool}
     */
    public static function resolveProgramExecutor(User $actor, Sekolah $sekolah, ProgramMantap $program, ?int $requestedId): array
    {
        $pelaksana = $requestedId ?? (int) $program->mentor_id;

        if ($pelaksana !== (int) $program->mentor_id) {
            Gate::forUser($actor)->authorize('assignPelaksanaBaru', $sekolah);
        }

        self::activeMentor($pelaksana);

        return [$pelaksana, $pelaksana !== (int) $sekolah->penugasanAktif()->first()?->mentor_id];
    }

    /**
     * Executor is the responsible mentor unless an admin designates another (PRD 13.4 input).
     * A follow-up session requires a responsible mentor; the initial training does not
     * (owner decision 28 Nov 2026), so it may be left without an executor.
     *
     * @return array{0: int|null, 1: bool} executor id, and whether it differs from the responsible mentor
     */
    public static function resolveExecutor(User $actor, Sekolah $sekolah, ?int $requestedId, bool $wajibPenanggungJawab = true): array
    {
        $penanggungJawab = $sekolah->penugasanAktif()->first()?->mentor_id;

        if ($penanggungJawab === null && $wajibPenanggungJawab) {
            throw DomainRuleViolation::withMessage('Sekolah belum memiliki mentor penanggung jawab.', 'mentor_pelaksana_id');
        }

        if ($requestedId === null) {
            return [$penanggungJawab === null ? null : (int) $penanggungJawab, false];
        }

        if ($requestedId === (int) $penanggungJawab) {
            return [$requestedId, false];
        }

        Gate::forUser($actor)->authorize('assignPelaksanaBaru', $sekolah);
        self::activeMentor($requestedId);

        return [$requestedId, true];
    }
}

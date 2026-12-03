<?php

namespace App\Domain\Program\Actions;

use App\Domain\Program\Enums\AktivitasProgram;
use App\Domain\Program\Enums\HasilKoordinasi;
use App\Domain\Program\Enums\StatusProgram;
use App\Domain\Program\Events\KoordinasiDilaporkan;
use App\Domain\Program\Models\ProgramMantap;
use App\Domain\Program\Support\ProgramProgress;
use App\Domain\Shared\Exceptions\DomainRuleViolation;
use App\Models\User;
use App\Support\Audit\AuditWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * The assigned mentor reports what the school agreed to. A confirmed school moves the programme to
 * Menunggu Penjadwalan; otherwise it stays in Koordinasi. The wishes are not an official schedule.
 *
 * Owner decision 2 Dec 2026: the report names its outcome (HasilKoordinasi). `bersedia` follows
 * from it, so scheduling works as before. The report is the conclusion and is stored on the
 * programme plus one log entry; it is separate from the mentor's activity entries.
 */
final class LaporkanKoordinasi
{
    private const FIELDS = ['bersedia', 'jadwal_diinginkan', 'waktu_diinginkan', 'jumlah_sesi_diusulkan', 'kebutuhan_teknis'];

    /**
     * @param  array<string, mixed>  $input  hasil_koordinasi (or legacy bersedia), catatan, [tanggal_aktivitas]; when bersedia also
     *                                       jadwal_diinginkan, waktu_diinginkan, jumlah_sesi_diusulkan,
     *                                       [kebutuhan_teknis]
     */
    public function handle(User $actor, ProgramMantap $program, array $input): ProgramMantap
    {
        Gate::forUser($actor)->authorize('laporkanKoordinasi', $program);

        // Callers that only send `bersedia` (earlier form) map to the matching outcome.
        if (blank($input['hasil_koordinasi'] ?? null) && isset($input['bersedia']) && $input['bersedia'] !== '') {
            $input['hasil_koordinasi'] = filter_var($input['bersedia'], FILTER_VALIDATE_BOOLEAN)
                ? HasilKoordinasi::Bersedia->value
                : HasilKoordinasi::BelumPasti->value;
        }

        $hasilInput = HasilKoordinasi::tryFrom((string) ($input['hasil_koordinasi'] ?? ''));
        $input['bersedia'] = $hasilInput?->bersedia();

        $data = Validator::make($input, [
            'hasil_koordinasi' => ['required', Rule::enum(HasilKoordinasi::class)],
            'bersedia' => ['required', 'boolean'],
            'jadwal_diinginkan' => ['nullable', 'required_if_accepted:bersedia', 'string', 'max:1000'],
            'waktu_diinginkan' => ['nullable', 'required_if_accepted:bersedia', 'string', 'max:255'],
            'jumlah_sesi_diusulkan' => ['nullable', 'required_if_accepted:bersedia', 'integer', 'min:1', 'max:50'],
            'kebutuhan_teknis' => ['nullable', 'string', 'max:2000'],
            'catatan' => ['required', 'string', 'max:2000'],
            'tanggal_aktivitas' => ['nullable', 'date', 'before_or_equal:today'],
        ], [
            'required' => ':attribute wajib diisi.',
            'required_if_accepted' => ':attribute wajib diisi.',
        ], [
            'hasil_koordinasi' => 'Hasil koordinasi',
            'bersedia' => 'Hasil koordinasi',
            'jadwal_diinginkan' => 'Pilihan hari dan tanggal',
            'waktu_diinginkan' => 'Waktu pelaksanaan',
            'jumlah_sesi_diusulkan' => 'Jumlah sesi',
            'catatan' => 'Catatan',
            'tanggal_aktivitas' => 'Tanggal koordinasi',
        ])->validate();

        $hasil = HasilKoordinasi::from($data['hasil_koordinasi']);
        $bersedia = $hasil->bersedia();

        $updated = DB::transaction(function () use ($actor, $program, $data, $bersedia, $hasil) {
            /** @var ProgramMantap $locked */
            $locked = ProgramMantap::query()->whereKey($program->getKey())->lockForUpdate()->firstOrFail();

            // The schedule may have been set between authorization and lock.
            if (! $locked->status->menerimaLaporanKoordinasi() || $locked->jumlah_sesi !== null) {
                throw DomainRuleViolation::withMessage('Jadwal program sudah ditetapkan; laporan koordinasi tidak dapat diubah.');
            }

            $sebelum = $locked->status;
            $laporan = [];

            foreach (self::FIELDS as $field) {
                $laporan[$field] = filled($data[$field] ?? null) ? $data[$field] : null;
            }

            $laporan['bersedia'] = $bersedia;
            $laporan['hasil_koordinasi'] = $hasil->value;

            $locked->fill($laporan + [
                'status' => $bersedia ? StatusProgram::MenungguPenjadwalan : StatusProgram::Koordinasi,
                'dikoordinasikan_at' => now(),
            ])->save();

            ProgramProgress::catat($locked, $actor,
                $bersedia ? AktivitasProgram::KoordinasiSelesai : AktivitasProgram::SekolahBelumBersedia,
                $sebelum, $data['catatan'], $data['tanggal_aktivitas'] ?? null, data: $laporan);

            AuditWriter::record('program_mantap.koordinasi', $actor, $locked, null,
                ['status' => $sebelum->value], $laporan + ['status' => $locked->status->value]);

            return $locked;
        });

        DB::afterCommit(fn () => KoordinasiDilaporkan::dispatch($updated->id, $actor->id));

        return $updated;
    }
}

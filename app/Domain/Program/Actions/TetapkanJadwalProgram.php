<?php

namespace App\Domain\Program\Actions;

use App\Domain\Jadwal\Actions\CreateSesiTindakLanjut;
use App\Domain\Program\Enums\AktivitasProgram;
use App\Domain\Program\Models\ProgramMantap;
use App\Domain\Program\Support\ProgramProgress;
use App\Domain\Sekolah\Models\Sekolah;
use App\Domain\Shared\Enums\StatusKegiatan;
use App\Domain\Shared\Exceptions\DomainRuleViolation;
use App\Models\User;
use App\Support\Audit\AuditWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * Admin Pusat sets the official schedule: the planned number of sessions and any number of them now
 * (the rest can follow). It can be run again to add sessions or to adjust the number. All session
 * rules come from CreateSesiTindakLanjut; existing sessions are changed with the schedule actions.
 */
final class TetapkanJadwalProgram
{
    public function __construct(private readonly CreateSesiTindakLanjut $createSesi) {}

    /**
     * @param  array<string, mixed>  $input  jumlah_sesi, jenis_kegiatan_id, sesi: list of sessions
     *                                       (see CreateSesiTindakLanjut, without jenis_kegiatan_id)
     */
    public function handle(User $actor, ProgramMantap $program, array $input): ProgramMantap
    {
        Gate::forUser($actor)->authorize('jadwalkan', $program);

        $data = Validator::make($input, [
            'jumlah_sesi' => ['required', 'integer', 'min:1', 'max:50'],
            'sesi' => ['present', 'array', 'max:50'],
            'sesi.*' => ['array'],
        ], ['required' => ':attribute wajib diisi.'], ['jumlah_sesi' => 'Jumlah sesi'])->validate();

        $sesiBaru = array_values($data['sesi']);

        return DB::transaction(function () use ($actor, $program, $input, $data, $sesiBaru) {
            // School first, then the programme: the same lock order as session reports.
            Sekolah::query()->whereKey($program->sekolah_id)->lockForUpdate()->firstOrFail();

            /** @var ProgramMantap $locked */
            $locked = ProgramMantap::query()->whereKey($program->getKey())->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('jadwalkan', $locked);

            $sebelum = $locked->status;
            $jumlahLama = $locked->jumlah_sesi;
            $jumlah = (int) $data['jumlah_sesi'];
            $aktif = $locked->kegiatan()->where('status', '<>', StatusKegiatan::Dibatalkan->value)->count();
            $total = $aktif + count($sesiBaru);

            if ($total === 0) {
                throw DomainRuleViolation::withMessage('Isi minimal satu sesi beserta tanggal dan waktunya.', 'sesi');
            }

            if ($total > $jumlah) {
                throw DomainRuleViolation::withMessage("Jumlah sesi ({$jumlah}) lebih kecil dari sesi yang dijadwalkan ({$total}).", 'jumlah_sesi');
            }

            if ($sesiBaru === [] && $jumlah === $jumlahLama) {
                throw DomainRuleViolation::withMessage('Tidak ada perubahan jadwal.');
            }

            $dibuat = [];

            foreach ($sesiBaru as $sesi) {
                $dibuat[] = $this->createSesi->handle($actor, $locked->sekolah,
                    ['jenis_kegiatan_id' => $input['jenis_kegiatan_id'] ?? null] + $sesi, $locked)->id;
            }

            $locked->jumlah_sesi = $jumlah;
            ProgramProgress::hitungStatus($locked);

            $rincian = ['jumlah_sesi' => $jumlah, 'jumlah_sesi_sebelum' => $jumlahLama, 'kegiatan_baru' => $dibuat];

            ProgramProgress::catat($locked, $actor, AktivitasProgram::JadwalDitetapkan, $sebelum, data: $rincian);

            AuditWriter::record('program_mantap.jadwal', $actor, $locked, null,
                ['status' => $sebelum->value, 'jumlah_sesi' => $jumlahLama],
                $rincian + ['status' => $locked->status->value]);

            return $locked;
        });
    }
}

<?php

namespace App\Domain\Program\Actions;

use App\Domain\Jadwal\Models\Kegiatan;
use App\Domain\Laporan\Actions\ReportKegiatan;
use App\Domain\Program\Enums\AktivitasProgram;
use App\Domain\Program\Enums\StatusProgram;
use App\Domain\Program\Models\ProgramMantap;
use App\Domain\Program\Support\ProgramProgress;
use App\Domain\Shared\Enums\StatusKegiatan;
use App\Domain\Shared\Exceptions\DomainRuleViolation;
use App\Models\User;
use App\Support\Audit\AuditWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * The assigned mentor adds a progress entry. Entries about a session go through ReportKegiatan, so
 * the session status, report revision and school progress stay in one write path.
 */
final class CatatAktivitasProgram
{
    public function __construct(private readonly ReportKegiatan $report) {}

    /**
     * @param  array<string, mixed>  $input  aktivitas, tanggal_aktivitas, catatan, [kegiatan_id]
     */
    public function handle(User $actor, ProgramMantap $program, array $input): ProgramMantap
    {
        Gate::forUser($actor)->authorize('catatAktivitas', $program);

        $data = Validator::make($input, [
            'aktivitas' => ['required', Rule::in(array_column(AktivitasProgram::dicatatMentor(), 'value'))],
            'tanggal_aktivitas' => ['required', 'date', 'before_or_equal:today'],
            'catatan' => ['required', 'string', 'max:2000'],
            'kegiatan_id' => ['nullable', 'integer'],
        ], ['required' => ':attribute wajib diisi.'], [
            'aktivitas' => 'Jenis aktivitas',
            'tanggal_aktivitas' => 'Tanggal aktivitas',
            'catatan' => 'Catatan',
        ])->validate();

        $aktivitas = AktivitasProgram::from($data['aktivitas']);

        if ($aktivitas->untukSesi()) {
            /** @var Kegiatan|null $sesi */
            $sesi = $program->kegiatan()
                ->whereIn('status', [StatusKegiatan::BelumDimulai->value, StatusKegiatan::SedangBerlangsung->value])
                ->find((int) ($data['kegiatan_id'] ?? 0));

            if ($sesi === null) {
                throw DomainRuleViolation::withMessage('Pilih sesi yang belum selesai dari program ini.', 'kegiatan_id');
            }

            $status = $aktivitas === AktivitasProgram::SesiSelesai ? StatusKegiatan::Selesai : StatusKegiatan::SedangBerlangsung;

            $this->report->handle($actor, $sesi, $status, $data['catatan'], null, $data['tanggal_aktivitas']);

            return $program->refresh();
        }

        return DB::transaction(function () use ($actor, $program, $data, $aktivitas) {
            /** @var ProgramMantap $locked */
            $locked = ProgramMantap::query()->whereKey($program->getKey())->lockForUpdate()->firstOrFail();
            $sebelum = $locked->status;

            if ($aktivitas === AktivitasProgram::MenghubungiNarahubung && $sebelum === StatusProgram::MenungguKoordinasi) {
                $locked->status = StatusProgram::Koordinasi;
                $locked->save();
            }

            ProgramProgress::catat($locked, $actor, $aktivitas, $sebelum, $data['catatan'], $data['tanggal_aktivitas']);

            AuditWriter::record('program_mantap.aktivitas', $actor, $locked, null,
                ['status' => $sebelum->value],
                ['status' => $locked->status->value, 'aktivitas' => $aktivitas->value, 'catatan' => $data['catatan']]);

            return $locked;
        });
    }
}

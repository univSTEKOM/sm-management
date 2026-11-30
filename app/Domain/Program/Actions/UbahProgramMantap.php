<?php

namespace App\Domain\Program\Actions;

use App\Domain\Program\Enums\AktivitasProgram;
use App\Domain\Program\Events\ProgramMantapDitugaskan;
use App\Domain\Program\Models\ProgramMantap;
use App\Domain\Program\Support\ProgramProgress;
use App\Domain\Program\Support\ProgramRules;
use App\Domain\Sekolah\Models\Sekolah;
use App\Domain\Shared\Enums\StatusKegiatan;
use App\Domain\Shared\Exceptions\DomainRuleViolation;
use App\Models\User;
use App\Support\Audit\AuditWriter;
use App\Support\Concurrency\OptimisticLock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Admin Pusat corrects the class or replaces the mentor. Open sessions executed by the previous
 * programme mentor move to the new one; finished sessions keep their history.
 */
final class UbahProgramMantap
{
    /**
     * @param  array<string, mixed>  $input  kategori_id, mentor_id
     */
    public function handle(User $actor, ProgramMantap $program, array $input): ProgramMantap
    {
        Gate::forUser($actor)->authorize('manage', $program);

        $data = Validator::make($input, [
            'kategori_id' => ['required', 'integer', Rule::exists('kategori_pelatihan', 'id')
                ->where(fn ($q) => $q->where('aktif', true)->orWhere('id', $program->kategori_id))],
            'mentor_id' => ['required', 'integer'],
        ], ['required' => ':attribute wajib diisi.'], ['kategori_id' => 'Kelas pelatihan', 'mentor_id' => 'Mentor'])->validate();

        $gantiMentor = (int) $data['mentor_id'] !== $program->mentor_id;

        if ($gantiMentor) {
            ProgramRules::mentorAktif((int) $data['mentor_id']);
        }

        $updated = DB::transaction(function () use ($actor, $program, $data, $gantiMentor) {
            Sekolah::query()->whereKey($program->sekolah_id)->lockForUpdate()->firstOrFail();

            /** @var ProgramMantap $locked */
            $locked = ProgramMantap::query()->whereKey($program->getKey())->lockForUpdate()->firstOrFail();
            $sebelum = $locked->only(['kategori_id', 'mentor_id']);

            $locked->fill(['kategori_id' => (int) $data['kategori_id'], 'mentor_id' => (int) $data['mentor_id']]);

            if (! $locked->isDirty()) {
                throw DomainRuleViolation::withMessage('Tidak ada perubahan data program.');
            }

            if ($locked->isDirty('kategori_id')) {
                ProgramRules::pastikanKelasBelumBerjalan($locked->sekolah_id, $locked->kategori_id, $locked->id);
            }

            $locked->save();

            if ($gantiMentor) {
                $penanggungJawab = $locked->sekolah->penugasanAktif()->first()?->mentor_id;
                $sesiTerbuka = $locked->kegiatan()
                    ->where('mentor_pelaksana_id', $sebelum['mentor_id'])
                    ->whereIn('status', [StatusKegiatan::BelumDimulai->value, StatusKegiatan::SedangBerlangsung->value])
                    ->lockForUpdate()
                    ->get();

                foreach ($sesiTerbuka as $sesi) {
                    $sesi->forceFill([
                        'mentor_pelaksana_id' => $locked->mentor_id,
                        'pelaksana_ditunjuk_khusus' => $penanggungJawab === null || (int) $penanggungJawab !== $locked->mentor_id,
                    ]);
                    OptimisticLock::bump($sesi);
                    $sesi->save();
                }
            }

            $sesudah = $locked->only(['kategori_id', 'mentor_id']);

            ProgramProgress::catat($locked, $actor, AktivitasProgram::ProgramDiubah, $locked->status,
                data: ['sebelum' => $sebelum, 'sesudah' => $sesudah]);

            AuditWriter::record('program_mantap.update', $actor, $locked, null, $sebelum, $sesudah);

            return $locked;
        });

        if ($gantiMentor) {
            DB::afterCommit(fn () => ProgramMantapDitugaskan::dispatch($updated->id, $actor->id));
        }

        return $updated;
    }
}

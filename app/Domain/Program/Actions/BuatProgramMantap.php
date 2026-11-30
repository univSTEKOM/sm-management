<?php

namespace App\Domain\Program\Actions;

use App\Domain\Program\Enums\AktivitasProgram;
use App\Domain\Program\Enums\StatusProgram;
use App\Domain\Program\Events\ProgramMantapDitugaskan;
use App\Domain\Program\Models\ProgramMantap;
use App\Domain\Program\Support\ProgramProgress;
use App\Domain\Program\Support\ProgramRules;
use App\Domain\Sekolah\Models\Sekolah;
use App\Domain\Shared\Enums\PosisiTahap;
use App\Domain\Shared\Enums\StatusKegiatan;
use App\Domain\Shared\Enums\Tahap;
use App\Domain\Shared\Exceptions\DomainRuleViolation;
use App\Models\User;
use App\Support\Audit\AuditWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Admin Pusat records the class a school chose and the mentor who will coordinate it. No date, link
 * or other technical detail is asked for: the schedule is a later, separate step.
 */
final class BuatProgramMantap
{
    /**
     * @param  array<string, mixed>  $input  kategori_id, mentor_id, [narahubung_nama], [narahubung_wa]
     */
    public function handle(User $actor, Sekolah $sekolah, array $input): ProgramMantap
    {
        Gate::forUser($actor)->authorize('createProgram', $sekolah);

        $data = Validator::make($input, [
            'kategori_id' => ['required', 'integer', Rule::exists('kategori_pelatihan', 'id')->where('aktif', true)],
            'mentor_id' => ['required', 'integer'],
        ], ['required' => ':attribute wajib diisi.'], ['kategori_id' => 'Kelas pelatihan', 'mentor_id' => 'Mentor'])->validate();
        $kontak = ProgramRules::kontak($input);
        $mentor = ProgramRules::mentorAktif((int) $data['mentor_id']);

        $program = DB::transaction(function () use ($actor, $sekolah, $data, $kontak, $mentor) {
            /** @var Sekolah $locked */
            $locked = Sekolah::query()->whereKey($sekolah->getKey())->lockForUpdate()->firstOrFail();

            // BR-TL-05: follow-up training starts after the initial training is done.
            if (! $locked->kegiatan()->where('tahap', Tahap::Awal->value)->where('status', StatusKegiatan::Selesai->value)->exists()) {
                throw DomainRuleViolation::withMessage('Program Sekolah Mantap hanya dapat dibuat setelah pelatihan awal selesai.', 'sekolah_id');
            }

            if ($locked->posisi_tahap === PosisiTahap::SelesaiProgram) {
                throw DomainRuleViolation::withMessage('Rangkaian tindak lanjut sekolah ini sudah selesai. Buka kembali sebelum menambah program.', 'sekolah_id');
            }

            ProgramRules::pastikanKelasBelumBerjalan($locked->id, (int) $data['kategori_id']);

            $program = ProgramMantap::create($kontak + [
                'sekolah_id' => $locked->id,
                'kategori_id' => (int) $data['kategori_id'],
                'mentor_id' => $mentor->id,
                'status' => StatusProgram::MenungguKoordinasi,
                'created_by' => $actor->id,
            ]);

            ProgramProgress::catat($program, $actor, AktivitasProgram::ProgramDibuat, null);

            AuditWriter::record('program_mantap.create', $actor, $program, null, null,
                $program->only(['sekolah_id', 'kategori_id', 'mentor_id', 'narahubung_nama', 'narahubung_wa']));

            return $program;
        });

        DB::afterCommit(fn () => ProgramMantapDitugaskan::dispatch($program->id, $actor->id));

        return $program;
    }
}

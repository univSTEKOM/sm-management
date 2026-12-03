<?php

namespace App\Domain\Program\Actions;

use App\Domain\Program\Enums\AktivitasProgram;
use App\Domain\Program\Enums\StatusProgram;
use App\Domain\Program\Events\ProgramMantapDitugaskan;
use App\Domain\Program\Models\ProgramMantap;
use App\Domain\Program\Support\ProgramProgress;
use App\Domain\Program\Support\ProgramRules;
use App\Domain\Sekolah\Models\Sekolah;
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

            // A school may take several classes (owner clarification 2 Dec 2026): a finished former
            // series or another class does not block a new class. Only the same class may not run twice.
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

    /**
     * Several classes for one school in one step (owner clarification 2 Dec 2026): each class
     * becomes its own programme with its own mentor. All or nothing: one refused class (e.g. the
     * same class still running) saves none. The contact, if filled, applies to every class; left
     * empty, every programme uses the school's primary contact (no duplicate contact data).
     *
     * @param  list<array{kategori_id: mixed, mentor_id: mixed}>  $kelas
     * @param  array<string, mixed>  $kontak  [narahubung_nama], [narahubung_wa]
     * @return list<ProgramMantap>
     */
    public function handleBanyak(User $actor, Sekolah $sekolah, array $kelas, array $kontak = []): array
    {
        Gate::forUser($actor)->authorize('createProgram', $sekolah);

        Validator::make(['kelas' => $kelas], [
            'kelas' => ['required', 'array', 'min:1', 'max:20'],
            'kelas.*.kategori_id' => ['required', 'integer', 'distinct'],
            'kelas.*.mentor_id' => ['required', 'integer'],
        ], [
            'kelas.required' => 'Pilih minimal satu kelas pelatihan.',
            'kelas.*.kategori_id.required' => 'Kelas pelatihan wajib dipilih.',
            'kelas.*.kategori_id.distinct' => 'Kelas pelatihan yang sama dipilih lebih dari sekali.',
            'kelas.*.mentor_id.required' => 'Mentor wajib dipilih untuk setiap kelas.',
        ])->validate();

        return DB::transaction(fn () => array_map(
            fn (array $baris) => $this->handle($actor, $sekolah, [
                'kategori_id' => $baris['kategori_id'],
                'mentor_id' => $baris['mentor_id'],
            ] + array_intersect_key($kontak, array_flip(['narahubung_nama', 'narahubung_wa']))),
            $kelas,
        ));
    }
}

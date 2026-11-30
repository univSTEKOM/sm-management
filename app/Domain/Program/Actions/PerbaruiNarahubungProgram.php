<?php

namespace App\Domain\Program\Actions;

use App\Domain\Program\Enums\AktivitasProgram;
use App\Domain\Program\Models\ProgramMantap;
use App\Domain\Program\Support\ProgramProgress;
use App\Domain\Program\Support\ProgramRules;
use App\Domain\Shared\Exceptions\DomainRuleViolation;
use App\Models\User;
use App\Support\Audit\AuditWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Updates the contact of one programme (assigned mentor or Admin Pusat). The school's own contact
 * data is untouched: changing it still goes through the proposal flow (BR-SCH-11).
 */
final class PerbaruiNarahubungProgram
{
    /**
     * @param  array<string, mixed>  $input  narahubung_nama, narahubung_wa (both optional)
     */
    public function handle(User $actor, ProgramMantap $program, array $input): ProgramMantap
    {
        Gate::forUser($actor)->authorize('updateKontak', $program);

        $kontak = ProgramRules::kontak($input);

        return DB::transaction(function () use ($actor, $program, $kontak) {
            /** @var ProgramMantap $locked */
            $locked = ProgramMantap::query()->whereKey($program->getKey())->lockForUpdate()->firstOrFail();
            $sebelum = $locked->only(['narahubung_nama', 'narahubung_wa']);

            $locked->fill($kontak);

            if (! $locked->isDirty()) {
                throw DomainRuleViolation::withMessage('Tidak ada perubahan narahubung.');
            }

            $locked->save();

            ProgramProgress::catat($locked, $actor, AktivitasProgram::NarahubungDiperbarui, $locked->status,
                data: ['sebelum' => $sebelum, 'sesudah' => $kontak]);

            AuditWriter::record('program_mantap.narahubung', $actor, $locked, null, $sebelum, $kontak);

            return $locked;
        });
    }
}

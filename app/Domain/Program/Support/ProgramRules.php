<?php

namespace App\Domain\Program\Support;

use App\Domain\Program\Models\ProgramMantap;
use App\Domain\Shared\Exceptions\DomainRuleViolation;
use App\Models\User;
use Illuminate\Support\Facades\Validator;

/** Validation shared by the programme actions. */
final class ProgramRules
{
    /**
     * Optional programme contact; blank strings become null.
     *
     * @param  array<string, mixed>  $input
     * @return array{narahubung_nama: string|null, narahubung_wa: string|null}
     */
    public static function kontak(array $input): array
    {
        $data = [];

        foreach (['narahubung_nama', 'narahubung_wa'] as $key) {
            $value = trim((string) ($input[$key] ?? ''));
            $data[$key] = $value === '' ? null : $value;
        }

        Validator::make($data, [
            'narahubung_nama' => ['nullable', 'string', 'max:255'],
            'narahubung_wa' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9][0-9 \-]{6,}$/'],
        ], [
            'narahubung_wa.regex' => 'Nomor WhatsApp hanya boleh berisi angka, spasi, tanda hubung, dan awalan +.',
        ])->validate();

        return $data;
    }

    public static function mentorAktif(int $id): User
    {
        $mentor = User::query()->whereKey($id)->where('role', 'mentor')->where('aktif', true)->first();

        if ($mentor === null) {
            throw DomainRuleViolation::withMessage('Pilih mentor yang aktif.', 'mentor_id');
        }

        return $mentor;
    }

    /** One unfinished programme per school and class. Call while the school row is locked. */
    public static function pastikanKelasBelumBerjalan(int $sekolahId, int $kategoriId, ?int $kecuali = null): void
    {
        $ada = ProgramMantap::query()
            ->where('sekolah_id', $sekolahId)
            ->where('kategori_id', $kategoriId)
            ->where('status', '<>', 'selesai')
            ->when($kecuali, fn ($q, $id) => $q->whereKeyNot($id))
            ->exists();

        if ($ada) {
            throw DomainRuleViolation::withMessage('Sekolah ini sudah memiliki program kelas tersebut yang belum selesai.', 'kategori_id');
        }
    }
}

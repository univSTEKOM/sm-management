<?php

namespace App\Domain\Master\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['nama', 'aktif'])]
class JenisKegiatan extends Model
{
    protected $table = 'jenis_kegiatan';

    /** Activity kind used when a form does not ask for one (owner decision 2 Dec 2026). */
    public const BAWAAN = 'Pelatihan';

    protected function casts(): array
    {
        return ['aktif' => 'boolean'];
    }

    /**
     * Owner decision 2 Dec 2026: every activity is a training, so the forms no longer show the kind.
     * New schedules get "Pelatihan" (or the first active kind if it was renamed or deactivated).
     */
    public static function bawaanId(): ?int
    {
        $id = self::query()->where('aktif', true)->where('nama', self::BAWAAN)->value('id')
            ?? self::query()->where('aktif', true)->orderBy('id')->value('id');

        return $id === null ? null : (int) $id;
    }
}

<?php

namespace App\Domain\Sertifikat\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** Dispatched after commit when Superadmin uploads or replaces an attendance recap. */
final class RekapPresensiDiunggah
{
    use Dispatchable;

    public function __construct(
        public readonly int $sertifikatId,
        public readonly int $actorId,
        public readonly bool $pengganti,
    ) {}
}

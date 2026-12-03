<?php

namespace App\Domain\Sertifikat\Events;

use App\Domain\Sertifikat\Enums\StatusProsesSertifikat;
use Illuminate\Foundation\Events\Dispatchable;

/** Dispatched after commit when Admin Sertifikat changes the processing status. */
final class StatusSertifikatDiubah
{
    use Dispatchable;

    public function __construct(
        public readonly int $sertifikatId,
        public readonly int $actorId,
        public readonly StatusProsesSertifikat $status,
    ) {}
}

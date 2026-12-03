<?php

namespace App\Domain\Sertifikat\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** Dispatched after commit when Admin Sertifikat records or replaces the SPS link. */
final class LinkSertifikatDisimpan
{
    use Dispatchable;

    public function __construct(
        public readonly int $sertifikatId,
        public readonly int $actorId,
        public readonly bool $pengganti,
    ) {}
}

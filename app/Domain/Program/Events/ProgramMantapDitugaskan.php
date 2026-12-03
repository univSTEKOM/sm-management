<?php

namespace App\Domain\Program\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** Dispatched after commit; the listener reloads the programme. */
final class ProgramMantapDitugaskan
{
    use Dispatchable;

    public function __construct(
        public readonly int $programId,
        public readonly int $actorId,
    ) {}
}

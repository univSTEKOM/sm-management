<?php

return [
    // Mentor read access (all schools and schedules, read-only) is fixed in AccessConfig by the
    // owner decision of 30 Nov 2026; the former A-01 switch no longer exists.

    // TD-04 (diputuskan): idle timeout in minutes, enforced server-side.
    'idle_timeout_minutes' => (int) env('IDLE_TIMEOUT_MINUTES', 60),
];

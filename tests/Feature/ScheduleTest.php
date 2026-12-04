<?php

/*
 * Scheduled commands (routes/console.php). The queue worker runs from the scheduler so queued
 * database notifications are delivered wherever `schedule:run` runs (TD-01 database queue).
 */

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

test('the scheduler runs the initial training status and a short-lived queue worker every minute', function () {
    $events = collect(app(Schedule::class)->events());
    $perintah = fn (string $nama) => $events->first(fn (Event $e) => str_contains((string) $e->command, $nama));

    $worker = $perintah('queue:work');

    expect($perintah('kegiatan:status-awal')?->expression)->toBe('* * * * *')
        ->and($worker)->not->toBeNull()
        ->and($worker->expression)->toBe('* * * * *')
        ->and($worker->command)->toContain('--stop-when-empty')->toContain('--max-time=50')
        ->and($worker->withoutOverlapping)->toBeTrue();
});

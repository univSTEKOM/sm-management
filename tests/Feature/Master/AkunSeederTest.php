<?php

use App\Domain\Jadwal\Models\Kegiatan;
use App\Domain\Sekolah\Models\Sekolah;
use App\Models\User;
use Database\Seeders\AkunSeeder;

test('AkunSeeder creates accounts only, without sample data, and can run twice', function () {
    $this->seed(AkunSeeder::class);
    $this->seed(AkunSeeder::class);

    expect(User::orderBy('email')->pluck('email')->all())->toBe(['mentor@demo.test', 'pusat@demo.test', 'sertifikat@demo.test', 'superadmin@demo.test'])
        ->and(Sekolah::count())->toBe(0)
        ->and(Kegiatan::count())->toBe(0);
});

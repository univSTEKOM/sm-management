<?php

namespace Database\Seeders;

use App\Domain\Shared\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Empty application with login accounts only: reference data plus one account per role, no schools or
 * schedules. Admin Cabang is not seeded because it needs a branch; create the branch first, then the
 * account, from the Superadmin panel. Existing accounts are left untouched.
 *
 * The password is "password" on local and testing; elsewhere SEED_PASSWORD must be set.
 */
class AkunSeeder extends Seeder
{
    private const AKUN = [
        'superadmin@demo.test' => ['Superadmin', Role::Superadmin],
        'pusat@demo.test' => ['Admin Pusat', Role::AdminPusat],
        'mentor@demo.test' => ['Mentor', Role::Mentor],
        'sertifikat@demo.test' => ['Admin Sertifikat', Role::AdminSertifikat],
    ];

    public function run(): void
    {
        $password = env('SEED_PASSWORD') ?: (app()->environment(['local', 'testing']) ? 'password' : null);

        if ($password === null) {
            throw new RuntimeException('Set SEED_PASSWORD before seeding accounts outside local or testing.');
        }

        $this->call(MasterDataSeeder::class);

        foreach (self::AKUN as $email => [$nama, $role]) {
            User::firstOrCreate(['email' => $email], [
                'name' => $nama,
                'password' => $password,
                'role' => $role,
                'aktif' => true,
                'wajib_ganti_password' => false,
            ]);
        }
    }
}

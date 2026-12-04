<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sidebar activity badges: when each user last opened a menu. Activities created after that moment
 * (and visible to the user) are "not yet reviewed". Independent of notifications.read_at.
 *
 * Existing users start from the moment of this migration, so the first deployment does not show
 * the whole history as new. Users created later start from their account creation.
 */
return new class extends Migration
{
    /** Same keys as App\Support\Navigation\MenuAktivitas at the time of this migration. */
    private const MENU = ['jadwal', 'kegiatan_saya', 'program_saya', 'sekolah_mentor'];

    public function up(): void
    {
        Schema::create('menu_tinjauan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('menu', 50);
            $table->timestampTz('ditinjau_at');
            $table->timestamps();

            $table->unique(['user_id', 'menu']);
        });

        $now = now();

        foreach (DB::table('users')->pluck('id') as $userId) {
            DB::table('menu_tinjauan')->insert(array_map(fn (string $menu) => [
                'user_id' => $userId, 'menu' => $menu, 'ditinjau_at' => $now, 'created_at' => $now, 'updated_at' => $now,
            ], self::MENU));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_tinjauan');
    }
};

<?php

namespace App\Support\Navigation;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * When a user last opened a menu (see AktivitasMenu).
 *
 * @property int $id
 * @property int $user_id
 * @property MenuAktivitas $menu
 * @property Carbon $ditinjau_at
 */
class MenuTinjauan extends Model
{
    protected $table = 'menu_tinjauan';

    protected $fillable = ['user_id', 'menu', 'ditinjau_at'];

    protected function casts(): array
    {
        return [
            'menu' => MenuAktivitas::class,
            'ditinjau_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

<?php

namespace App\Support\MySalmo;

use Illuminate\Support\Facades\DB;

final class Storage
{
    public const COOKIE = 'mysalmo_session';

    public const TOKEN_TTL_MINUTES = 60 * 24 * 14;

    public static function table(string $name): string
    {
        return (DB::getDriverName() === 'pgsql' ? 'mysalmo.' : 'mysalmo_').$name;
    }

    public static function publicAccount(object $account): array
    {
        return ['id' => (int) $account->id, 'name' => $account->name, 'email' => $account->email];
    }
}

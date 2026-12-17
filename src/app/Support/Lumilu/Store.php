<?php

namespace App\Support\Lumilu;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;

final class Store
{
    public static function table(string $name): string
    {
        return (DB::getDriverName() === 'pgsql' ? 'lumilu.' : 'lumilu_').$name;
    }

    public static function fail(string $code, int $status = 400): never
    {
        throw new HttpResponseException(response()->json(['error' => $code], $status)->header('Cache-Control', 'no-store'));
    }

    public static function reserve(string $key, int $limit, int $seconds = 86400): void
    {
        $window = intdiv(now()->timestamp, $seconds);
        $key = hash('sha256', $key.':'.$window);
        DB::table(self::table('rates'))->insertOrIgnore(['key' => $key, 'count' => 0, 'expires_at' => now()->addSeconds($seconds * 2)]);
        if (! DB::table(self::table('rates'))->where('key', $key)->where('count', '<', $limit)->increment('count')) {
            self::fail('RATE_LIMITED', 429);
        }
    }

    public static function session(string $kind, string $owner, ?int $family = null): string
    {
        $token = bin2hex(random_bytes(32));
        DB::table(self::table('sessions'))->insert(['token_hash' => hash('sha256', $token), 'kind' => $kind, 'owner' => $owner, 'family_id' => $family, 'expires_at' => $kind === 'access' ? now()->addMinutes(30) : now()->addDays(30)]);

        return $token;
    }
}

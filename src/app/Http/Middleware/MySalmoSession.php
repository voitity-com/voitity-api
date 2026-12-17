<?php

namespace App\Http\Middleware;

use App\Support\MySalmo\Storage;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class MySalmoSession
{
    public function handle(Request $request, Closure $next, string $required = 'optional'): Response
    {
        $safe = in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true);
        if (! $safe && ! $request->isJson()) {
            return response()->json(['message' => 'Use application/json.'], 415);
        }

        // The same-origin static frontend sends JSON. The origin check also protects
        // authenticated cookie writes if CORS elsewhere in Voitity changes.
        $origin = $request->headers->get('Origin');
        if (! $safe && $origin !== null && ! $this->firstParty($origin)) {
            return response()->json(['message' => 'Origin forbidden.'], 403);
        }

        $token = $request->bearerToken() ?? $request->cookie(Storage::COOKIE);
        $hash = is_string($token) && preg_match('/^[a-f0-9]{64}$/D', $token)
            ? hash('sha256', $token) : null;
        $account = $hash ? DB::table(Storage::table('sessions').' as s')
            ->join(Storage::table('accounts').' as a', 'a.id', '=', 's.account_id')
            ->where('s.token_hash', $hash)
            ->where('s.expires_at', '>', now())
            ->first(['a.id', 'a.email', 'a.name']) : null;

        if ($required === 'required' && $account === null) {
            return response()->json(['message' => 'Unauthenticated.'], 401)
                ->header('Cache-Control', 'private, no-store');
        }

        $request->attributes->set('mysalmo.account', $account);
        $request->attributes->set('mysalmo.token_hash', $hash);
        $result = $next($request);
        $result->headers->set('Cache-Control', 'private, no-store');

        return $result;
    }

    private function firstParty(string $origin): bool
    {
        $allowed = ['https://mysalmo.com', 'https://www.mysalmo.com'];
        if (app()->environment('local', 'testing')) {
            return in_array($origin, $allowed, true)
                || (bool) preg_match('#^http://(?:localhost|127\.0\.0\.1)(?::[0-9]{1,5})?$#D', $origin);
        }

        return in_array($origin, $allowed, true)
            || $origin === config('mysalmo.preview_origin');
    }
}

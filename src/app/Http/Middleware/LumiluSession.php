<?php

namespace App\Http\Middleware;

use App\Support\Lumilu\Store;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class LumiluSession
{
    public function handle(Request $request, Closure $next, string $required = 'guest'): Response
    {
        $family = $request->bearerToken();
        $token = $family ?: $request->header('X-Lumilu-Guest');
        $session = is_string($token) && preg_match('/^[a-f0-9]{64}$/D', $token)
            ? DB::table(Store::table('sessions'))->where('token_hash', hash('sha256', $token))->where('kind', $family ? 'access' : 'guest')->where('expires_at', '>', now())->first() : null;
        if (! $session || ($required === 'family' && ! $session->family_id)) {
            return response()->json(['error' => 'SESSION_EXPIRED'], 401)->header('Cache-Control', 'no-store');
        }
        $request->attributes->set('lumilu.session', $session);
        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}

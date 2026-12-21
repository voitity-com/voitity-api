<?php

namespace App\Http\Controllers\api\v1\Lumilu;

use App\Http\Requests\Lumilu\AvatarRequest;
use App\Support\Lumilu\Avatars;
use App\Support\Lumilu\ClientAddress;
use App\Support\Lumilu\Store;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class AvatarController
{
    public function session(Request $request)
    {
        Store::reserve('session:'.ClientAddress::from($request), 10, 3600);

        return response()->json(['status' => 'guest', 'guestToken' => Store::session('guest', 'guest:'.bin2hex(random_bytes(16)))]);
    }

    public function store(AvatarRequest $request, Avatars $avatars)
    {
        return response()->json($avatars->create($request->attributes->get('lumilu.session'), $request->validated(), ClientAddress::from($request)));
    }

    public function show(Request $request, Avatars $avatars, string $id)
    {
        return response()->json($avatars->public($avatars->own($request->attributes->get('lumilu.session')->owner, $id)));
    }

    public function profile(Request $request, Avatars $avatars)
    {
        $job = $avatars->latest($request->attributes->get('lumilu.session')->owner);

        return response()->json($job ? $avatars->public($avatars->own($job->owner, $job->id)) : ['status' => 'empty']);
    }

    public function latest(Request $request, Avatars $avatars)
    {
        $owner = $request->attributes->get('lumilu.session')->owner;
        $job = $avatars->latestAttempt($owner);

        return response()->json($job ? $avatars->public($avatars->own($owner, $job->id)) : ['status' => 'empty']);
    }

    public function update(AvatarRequest $request, Avatars $avatars)
    {
        $job = $avatars->latest($request->attributes->get('lumilu.session')->owner);
        if (! $job) {
            Store::fail('AVATAR_NOT_FOUND', 404);
        }
        DB::table(Store::table('avatars'))->where('id', $job->id)->where('owner', $job->owner)->update(['profile' => json_encode($request->validated()), 'updated_at' => now()]);

        return response()->json($avatars->public($avatars->own($job->owner, $job->id)));
    }

    public function claim(Request $request, Avatars $avatars)
    {
        $token = $request->input('guestToken');
        if (! is_string($token) || strlen($token) !== 64) {
            Store::fail('SESSION_EXPIRED', 401);
        }
        $family = $request->attributes->get('lumilu.session');

        return DB::transaction(function () use ($token, $family, $avatars) {
            DB::table(Store::table('families'))->where('id', $family->family_id)->lockForUpdate()->first();
            $guest = DB::table(Store::table('sessions'))->where('token_hash', hash('sha256', $token))->where('kind', 'guest')->where('expires_at', '>', now())->lockForUpdate()->first();
            if (! $guest) {
                Store::fail('SESSION_EXPIRED', 401);
            }
            if ($avatars->latest($family->owner)) {
                Store::fail('ACCOUNT_HAS_AVATAR', 409);
            }
            $job = DB::table(Store::table('avatars'))->where('owner', $guest->owner)->where('status', '<>', 'FAILED')->orderByDesc('created_at')->lockForUpdate()->first();
            if (! $job) {
                return response()->json(['status' => 'no_avatar']);
            }
            DB::table(Store::table('avatars'))->where('owner', $guest->owner)->update(['owner' => $family->owner, 'expires_at' => null]);
            DB::table(Store::table('sessions'))->where('token_hash', $guest->token_hash)->delete();

            return response()->json($avatars->public($avatars->own($family->owner, $job->id)));
        });
    }

    public function logout(Request $request)
    {
        DB::table(Store::table('sessions'))->where('family_id', $request->attributes->get('lumilu.session')->family_id)->delete();

        return response()->json(['status' => 'signed_out']);
    }

    public function delete(Request $request, Avatars $avatars)
    {
        $session = $request->attributes->get('lumilu.session');
        DB::transaction(function () use ($session, $avatars) {
            DB::table(Store::table('families'))->where('id', $session->family_id)->lockForUpdate()->first();
            $jobs = DB::table(Store::table('avatars'))->where('owner', $session->owner)->lockForUpdate()->get();
            foreach ($jobs as $job) {
                $avatars->remove($job);
            }
            DB::table(Store::table('families'))->where('id', $session->family_id)->delete();
        });

        return response()->json(['status' => 'deleted']);
    }
}

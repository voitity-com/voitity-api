<?php

namespace App\Http\Controllers\api\v1\MySalmo;

use App\Http\Requests\MySalmo\RegisterRequest;
use App\Jobs\SendMySalmoMail;
use App\Support\MySalmo\Storage;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Cookie;

final class AccountController
{
    // A fixed hash makes an unknown account use the same password-check path.
    private const DUMMY_HASH = '$2y$12$LMFjtFsH3yp2VP0vujmmlOCflV1S6AmLrFtIevQqkpqldGoJg9AW6';

    public function register(RegisterRequest $request): JsonResponse
    {
        $attributes = $request->validated();
        $password = $attributes['password'];
        unset($attributes['password']);

        try {
            return DB::transaction(function () use ($request, $attributes, $password) {
                $id = DB::table(Storage::table('accounts'))->insertGetId([
                    ...$attributes, 'password' => Hash::make($password), 'created_at' => now(), 'updated_at' => now(),
                ]);

                SendMySalmoMail::dispatch($attributes['email'], $request->input('lang') === 'en' ? 'en' : 'es')->afterCommit();

                return $this->startSession($request, (object) [...$attributes, 'id' => $id], 201);
            });
        } catch (UniqueConstraintViolationException) {
            return response()->json(['message' => 'There is already an account for this email.'], 409);
        }
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => 'required|email:rfc|max:254', 'password' => 'required|string|max:72']);
        $email = Str::lower($data['email']);
        $key = 'mysalmo:login:'.hash('sha256', $email.'|'.$request->ip());
        if (RateLimiter::tooManyAttempts($key, 8)) {
            return response()->json(['message' => 'Too many attempts. Try again in a minute.'], 429)
                ->header('Retry-After', (string) RateLimiter::availableIn($key));
        }

        $account = DB::table(Storage::table('accounts'))->where('email', $email)->first();
        $verified = strlen($data['password']) <= 72
            && Hash::check($data['password'], $account->password ?? self::DUMMY_HASH);
        if (! $account || ! $verified) {
            RateLimiter::hit($key, 60);

            return response()->json(['message' => 'Email or password is incorrect.'], 401);
        }
        RateLimiter::clear($key);

        if (Hash::needsRehash($account->password)) {
            $updated = Hash::make($data['password']);
            if (! DB::table(Storage::table('accounts'))->where('id', $account->id)->where('password', $account->password)
                ->update(['password' => $updated, 'updated_at' => now()])) {
                return response()->json(['message' => 'Email or password is incorrect.'], 401);
            }
            $account->password = $updated;
        }

        return $this->startSession($request, $account);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => Storage::publicAccount($request->attributes->get('mysalmo.account'))]);
    }

    public function logout(Request $request): JsonResponse
    {
        $this->revokeCurrent($request);

        $response = response()->json(['data' => null]);

        return $request->bearerToken() ? $response : $response->withCookie($this->cookie('', -1));
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate(['current_password' => 'required|string|max:72']);
        $id = $request->attributes->get('mysalmo.account')->id;
        DB::transaction(function () use ($id, $data) {
            $account = DB::table(Storage::table('accounts'))->where('id', $id)->lockForUpdate()->first();
            if (! $account || strlen($data['current_password']) > 72 || ! Hash::check($data['current_password'], $account->password)) {
                throw ValidationException::withMessages(['current_password' => ['The current password is incorrect.']]);
            }

            // Foreign keys remove every session, favorite and recovery token belonging to this account.
            DB::table(Storage::table('accounts'))->where('id', $id)->delete();
        });

        $response = response()->json(['data' => null]);

        return $request->bearerToken() ? $response : $response->withCookie($this->cookie('', -1));
    }

    private function revokeCurrent(Request $request): void
    {
        if ($hash = $request->attributes->get('mysalmo.token_hash')) {
            DB::table(Storage::table('sessions'))->where('token_hash', $hash)->delete();
        }
    }

    private function startSession(Request $request, object $account, int $status = 200): JsonResponse
    {
        $token = bin2hex(random_bytes(32));
        DB::transaction(function () use ($request, $account, $token) {
            $saved = DB::table(Storage::table('accounts'))->where('id', $account->id)->lockForUpdate()->first();
            if (! $saved || (isset($account->password) && ! hash_equals($saved->password, $account->password))) {
                throw new HttpResponseException(response()->json(['message' => 'Email or password is incorrect.'], 401));
            }
            $this->revokeCurrent($request);
            DB::table(Storage::table('sessions'))->where('account_id', $account->id)->where('expires_at', '<=', now())->delete();
            DB::table(Storage::table('sessions'))->insert([
                'account_id' => $account->id,
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addMinutes(Storage::TOKEN_TTL_MINUTES),
            ]);
        });

        $data = ['data' => Storage::publicAccount($account)];
        if ($request->routeIs('mysalmo.mobile.*')) {
            return response()->json($data + ['token' => $token], $status);
        }

        return response()->json($data, $status)->withCookie($this->cookie($token, Storage::TOKEN_TTL_MINUTES));
    }

    private function cookie(string $token, int $minutes): Cookie
    {
        // The browser sees the MySalmo host. The shared Laravel cookie jar defaults to BigMelo's domain.
        return new Cookie(
            name: Storage::COOKIE,
            value: $token,
            expire: now()->addMinutes($minutes),
            path: '/api/v1/mysalmo',
            domain: null,
            secure: ! app()->environment('local', 'testing'),
            httpOnly: true,
            sameSite: Cookie::SAMESITE_STRICT,
        );
    }
}

<?php

namespace App\Http\Controllers\api\v1\Lumilu;

use App\Http\Requests\Lumilu\AuthRequest;
use App\Jobs\SendLumiluCode;
use App\Support\Lumilu\ClientAddress;
use App\Support\Lumilu\Store;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

final class AuthController
{
    public function __invoke(AuthRequest $request, string $action)
    {
        Store::reserve('auth:'.$action.':'.ClientAddress::from($request), in_array($action, ['login', 'refresh'], true) ? 30 : 5, 3600);
        $data = $request->validated();
        $email = strtolower(trim($data['email'] ?? ''));
        if ($action === 'refresh') {
            return DB::transaction(function () use ($data) {
                $row = DB::table(Store::table('sessions'))->where('token_hash', hash('sha256', $data['refreshToken']))->where('kind', 'refresh')->where('expires_at', '>', now())->lockForUpdate()->first();
                if (! $row) {
                    Store::fail('SESSION_EXPIRED', 401);
                }
                DB::table(Store::table('sessions'))->where('token_hash', $row->token_hash)->delete();

                return response()->json($this->tokens($row->family_id));
            });
        }
        $family = DB::table(Store::table('families'))->where('email', $email)->first();
        if ($action === 'register') {
            if ($family) {
                Store::fail('ACCOUNT_EXISTS', 409);
            }
            try {
                DB::transaction(function () use ($data, $email) {
                    $id = DB::table(Store::table('families'))->insertGetId(['email' => $email, 'name' => trim($data['adultName']), 'password' => Hash::make($data['password']), 'created_at' => now(), 'updated_at' => now()]);
                    $this->sendCode($id, $email, 'verify');
                });
            } catch (UniqueConstraintViolationException) {
                Store::fail('ACCOUNT_EXISTS', 409);
            }

            return response()->json(['status' => 'verification_required']);
        }
        if ($action === 'login') {
            $hash = $family->password ?? '$2y$12$LMFjtFsH3yp2VP0vujmmlOCflV1S6AmLrFtIevQqkpqldGoJg9AW6';
            $valid = Hash::check($data['password'], $hash);
            if (! $family || ! $valid) {
                Store::fail('INVALID_CREDENTIALS', 401);
            }
            if (! $family->verified_at) {
                Store::fail('VERIFICATION_REQUIRED', 409);
            }

            return response()->json($this->tokens($family->id));
        }
        if ($action === 'resend' || $action === 'forgot') {
            if ($family && ($action === 'forgot' || ! $family->verified_at)) {
                Store::reserve('code-mail:'.$action.':'.$family->id, 3, 3600);
                $this->sendCode($family->id, $email, $action === 'forgot' ? 'reset' : 'verify');
            }

            return response()->json(['status' => 'code_sent']);
        }
        if (in_array($action, ['verify', 'reset'], true)) {
            $purpose = $action === 'verify' ? 'verify' : 'reset';
            // A separate committed attempt counter survives an invalid-code response.
            if (! $family) {
                Store::fail('INVALID_CODE');
            }
            Store::reserve('code-attempt:'.$purpose.':'.$family->id, 5, 900);

            return DB::transaction(function () use ($family, $purpose, $data) {
                $record = DB::table(Store::table('codes'))->where('family_id', $family->id)->where('purpose', $purpose)->where('expires_at', '>', now())->lockForUpdate()->first();
                if (! $record || ! Hash::check($data['code'], $record->code_hash)) {
                    Store::fail('INVALID_CODE');
                }
                DB::table(Store::table('codes'))->where('family_id', $family->id)->where('purpose', $purpose)->delete();
                $update = $purpose === 'verify' ? ['verified_at' => now()] : ['password' => Hash::make($data['password'])];
                DB::table(Store::table('families'))->where('id', $family->id)->update($update + ['updated_at' => now()]);
                if ($purpose === 'reset') {
                    DB::table(Store::table('sessions'))->where('family_id', $family->id)->delete();
                }

                return response()->json(['status' => $purpose === 'verify' ? 'verified' : 'password_updated']);
            });
        }
        Store::fail('NOT_FOUND', 404);
    }

    private function sendCode(int $id, string $email, string $purpose): void
    {
        $code = (string) random_int(100000, 999999);
        DB::table(Store::table('codes'))->updateOrInsert(['family_id' => $id, 'purpose' => $purpose], ['code_hash' => Hash::make($code), 'attempts' => 0, 'expires_at' => now()->addMinutes(15)]);
        SendLumiluCode::dispatch($email, $code, $purpose)->afterCommit();
    }

    private function tokens(int $id): array
    {
        $owner = 'family:'.$id;

        return ['status' => 'signed_in', 'accessToken' => Store::session('access', $owner, $id), 'refreshToken' => Store::session('refresh', $owner, $id), 'expiresIn' => 1800];
    }
}

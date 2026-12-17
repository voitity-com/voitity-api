<?php

namespace App\Http\Controllers\api\v1\MySalmo;

use App\Jobs\SendMySalmoMail;
use App\Support\MySalmo\Storage;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class PasswordController
{
    public function forgot(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => 'required|email:rfc|max:254']);
        $email = Str::lower($data['email']);
        $language = $request->input('lang') === 'en' ? 'en' : 'es';
        RateLimiter::attempt('mysalmo:recovery:'.hash('sha256', $email), 2, function () use ($email, $language) {
            DB::transaction(function () use ($email, $language) {
                $account = DB::table(Storage::table('accounts'))->where('email', $email)->lockForUpdate()->first();
                if ($account === null) {
                    return;
                }

                $token = bin2hex(random_bytes(32));
                DB::table(Storage::table('password_resets'))->updateOrInsert(['account_id' => $account->id], [
                    'token_hash' => hash('sha256', $token),
                    'expires_at' => now()->addMinutes(30),
                ]);
                SendMySalmoMail::dispatch($account->email, $language, $token)->afterCommit();
            });
        }, 300);

        return response()->json(['data' => null], 202);
    }

    public function reset(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => 'required|string|regex:/^[a-f0-9]{64}$/D',
            'password' => $this->passwordRules(),
        ]);
        $hash = hash('sha256', $data['token']);
        $password = Hash::make($data['password']);
        DB::transaction(function () use ($hash, $password) {
            $resets = DB::table(Storage::table('password_resets'));
            $id = (clone $resets)->where('token_hash', $hash)->value('account_id');
            $account = DB::table(Storage::table('accounts'))->where('id', $id)->lockForUpdate()->first();
            $used = $account ? $resets->where('account_id', $id)->where('token_hash', $hash)
                ->where('expires_at', '>', now())->delete() : 0;
            if ($used !== 1) {
                throw ValidationException::withMessages(['token' => ['This recovery link is invalid or expired.']]);
            }

            $this->updatePassword($id, $password);
            DB::table(Storage::table('sessions'))->where('account_id', $id)->delete();
        });

        return response()->json(['data' => null]);
    }

    public function change(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => 'required|string|max:72',
            'password' => $this->passwordRules(),
        ]);
        $id = $request->attributes->get('mysalmo.account')->id;
        $active = $request->attributes->get('mysalmo.token_hash');
        DB::transaction(function () use ($id, $data, $active) {
            $account = DB::table(Storage::table('accounts'))->where('id', $id)->lockForUpdate()->first();
            if (! $account || strlen($data['current_password']) > 72 || ! Hash::check($data['current_password'], $account->password)) {
                throw ValidationException::withMessages(['current_password' => ['The current password is incorrect.']]);
            }

            $this->updatePassword($id, Hash::make($data['password']));
            DB::table(Storage::table('password_resets'))->where('account_id', $id)->delete();
            DB::table(Storage::table('sessions'))->where('account_id', $id)->where('token_hash', '<>', $active)->delete();
        });

        return response()->json(['data' => null]);
    }

    private function passwordRules(): array
    {
        return ['required', 'string', 'min:10', 'confirmed', function (string $attribute, mixed $value, Closure $fail) {
            if (is_string($value) && strlen($value) > 72) {
                $fail('The password may not exceed 72 bytes.');
            }
        }];
    }

    private function updatePassword(int $id, string $password): void
    {
        DB::table(Storage::table('accounts'))->where('id', $id)->update(['password' => $password, 'updated_at' => now()]);
    }
}

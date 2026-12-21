<?php

namespace App\Support\Lumilu;

use App\Enums\LumiluAvatarStatus as Status;
use App\Jobs\ProcessLumiluAvatar;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class Avatars
{
    public function disk()
    {
        return Storage::disk(config('lumilu.disk'));
    }

    public function public(object $job): array
    {
        $result = ['id' => $job->id, 'status' => $job->status, 'profile' => json_decode($job->profile, true), 'error' => $job->status === Status::Failed->value ? ($job->error ?? 'GENERATION_FAILED') : ''];
        $result['phase'] = match ($job->status) {
            Status::Succeeded->value => 'READY',
            Status::Failed->value => 'FAILED',
            default => $job->provider_attempts > 1 ? 'RETRYING' : ($job->provider_id ? 'GENERATING' : 'QUEUED'),
        };
        $result['elapsedSeconds'] = (int) now()->diffInSeconds($job->created_at, true);
        if ($job->image_key) {
            $result['imageUrl'] = $this->disk()->temporaryUrl($job->image_key, now()->addMinutes(15));
        }

        return $result;
    }

    public function own(string $owner, string $id): object
    {
        $job = DB::table(Store::table('avatars'))->where('id', $id)->where('owner', $owner)->first();
        if (! $job || ($job->expires_at && now()->isAfter($job->expires_at))) {
            Store::fail('AVATAR_NOT_FOUND', 404);
        }
        if ($job->status === Status::Creating->value && now()->diffInSeconds($job->created_at, true) > 900) {
            $this->fail($id, 'GENERATION_TIMEOUT');
            $job = DB::table(Store::table('avatars'))->where('id', $id)->where('owner', $owner)->first();
        }

        return $job;
    }

    public function latest(string $owner): ?object
    {
        return DB::table(Store::table('avatars'))->where('owner', $owner)->where('status', '<>', Status::Failed->value)->orderByDesc('created_at')->first();
    }

    public function latestAttempt(string $owner): ?object
    {
        return DB::table(Store::table('avatars'))->where('owner', $owner)->orderByDesc('created_at')->orderByDesc('id')->first();
    }

    public function create(object $session, array $body, string $ip): array
    {
        if (($body['consent'] ?? null) !== true) {
            Store::fail('CONSENT_REQUIRED');
        }
        $bytes = base64_decode($body['photo'], true);
        $info = $bytes ? @getimagesizefromstring($bytes) : false;
        if (! $info || ! in_array($info['mime'], ['image/png', 'image/jpeg'], true) || min($info[0], $info[1]) < 64 || max($info[0], $info[1]) > 4096) {
            Store::fail('INVALID_PHOTO');
        }
        if (strlen($bytes) > 2 * 1024 * 1024) {
            Store::fail('PHOTO_TOO_LARGE', 413);
        }
        $profile = array_intersect_key($body, array_flip(['name', 'age', 'size', 'gender']));
        $inputHash = hash('sha256', $bytes.json_encode($profile));
        $job = DB::transaction(function () use ($session, $body, $ip, $bytes, $info, $profile, $inputHash) {
            // Serialize per family or guest so retries cannot launch duplicate paid jobs.
            if ($session->family_id) {
                DB::table(Store::table('families'))->where('id', $session->family_id)->lockForUpdate()->first();
            } else {
                DB::table(Store::table('sessions'))->where('token_hash', $session->token_hash)->lockForUpdate()->first();
            }
            $existing = DB::table(Store::table('avatars'))->where('owner', $session->owner)->where('request_id', $body['requestId'])->first();
            if ($existing) {
                if (! hash_equals($existing->input_hash, $inputHash)) {
                    Store::fail('REQUEST_CONFLICT', 409);
                }

                return $existing;
            }
            $active = DB::table(Store::table('avatars'))->where('owner', $session->owner)->where('status', Status::Creating->value)->first();
            if ($active) {
                $active = $this->own($session->owner, $active->id);
                if ($active->status === Status::Creating->value) {
                    throw new HttpResponseException(response()->json(array_replace($this->public($active), ['error' => 'AVATAR_IN_PROGRESS']), 409)->header('Cache-Control', 'no-store'));
                }
            }
            Store::reserve('avatar-owner:'.$session->owner, 3);
            Store::reserve('avatar-ip:'.$ip, 5);
            Store::reserve('avatar-global', config('lumilu.daily_avatar_limit'));
            $id = (string) Str::uuid();
            $key = 'lumilu/photos/'.$id.($info['mime'] === 'image/png' ? '.png' : '.jpg');
            $this->disk()->put($key, $bytes, ['visibility' => 'private', 'ContentType' => $info['mime']]);
            DB::table(Store::table('avatars'))->insert(['id' => $id, 'owner' => $session->owner, 'profile' => json_encode($profile), 'request_id' => $body['requestId'], 'input_hash' => $inputHash, 'status' => Status::Creating->value, 'photo_key' => $key, 'created_at' => now(), 'updated_at' => now(), 'expires_at' => $session->family_id ? null : now()->addDays(30)]);
            ProcessLumiluAvatar::dispatch($id)->afterCommit();

            return $this->own($session->owner, $id);
        });

        return $this->public($job);
    }

    public function remove(object $job): void
    {
        $this->disk()->delete(array_filter([$job->photo_key, $job->image_key]));
        DB::table(Store::table('avatars'))->where('id', $job->id)->delete();
    }

    public function fail(string $id, string $error = 'GENERATION_FAILED'): void
    {
        $job = DB::table(Store::table('avatars'))->where('id', $id)->first();
        if (! $job || $job->status !== Status::Creating->value) {
            return;
        }
        $this->disk()->delete($job->photo_key);
        DB::table(Store::table('avatars'))->where('id', $id)->where('status', Status::Creating->value)->update(['status' => Status::Failed->value, 'error' => $error, 'updated_at' => now()]);
        Log::warning('Lumilu avatar failed', ['avatar_id' => $id, 'reason' => $error, 'provider_started' => (bool) $job->provider_id]);
    }
}

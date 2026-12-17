<?php

namespace App\Support\Lumilu;

use App\Enums\LumiluAvatarStatus as Status;
use App\Jobs\ProcessLumiluAvatar;
use Illuminate\Support\Facades\DB;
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
        $result = ['id' => $job->id, 'status' => $job->status, 'profile' => json_decode($job->profile, true), 'error' => $job->error ?? ''];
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

        return $job;
    }

    public function latest(string $owner): ?object
    {
        return DB::table(Store::table('avatars'))->where('owner', $owner)->where('status', '<>', Status::Failed->value)->orderByDesc('created_at')->first();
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
        $job = DB::transaction(function () use ($session, $body, $ip, $bytes, $info) {
            // Serialize per family or guest so retries cannot launch duplicate paid jobs.
            if ($session->family_id) {
                DB::table(Store::table('families'))->where('id', $session->family_id)->lockForUpdate()->first();
            } else {
                DB::table(Store::table('sessions'))->where('token_hash', $session->token_hash)->lockForUpdate()->first();
            }
            if ($existing = $this->latest($session->owner)) {
                return $existing;
            }
            Store::reserve('avatar-owner:'.$session->owner, 3);
            Store::reserve('avatar-ip:'.$ip, 5);
            Store::reserve('avatar-global', config('lumilu.daily_avatar_limit'));
            $id = (string) Str::uuid();
            $key = 'lumilu/photos/'.$id.($info['mime'] === 'image/png' ? '.png' : '.jpg');
            $this->disk()->put($key, $bytes, ['visibility' => 'private', 'ContentType' => $info['mime']]);
            DB::table(Store::table('avatars'))->insert(['id' => $id, 'owner' => $session->owner, 'profile' => json_encode(array_intersect_key($body, array_flip(['name', 'age', 'size', 'gender']))), 'status' => Status::Creating->value, 'photo_key' => $key, 'created_at' => now(), 'updated_at' => now(), 'expires_at' => $session->family_id ? null : now()->addDays(30)]);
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

    public function fail(string $id): void
    {
        $job = DB::table(Store::table('avatars'))->where('id', $id)->first();
        if (! $job || $job->status !== Status::Creating->value) {
            return;
        }
        $this->disk()->delete($job->photo_key);
        DB::table(Store::table('avatars'))->where('id', $id)->where('status', Status::Creating->value)->update(['status' => Status::Failed->value, 'error' => 'GENERATION_FAILED', 'updated_at' => now()]);
    }
}

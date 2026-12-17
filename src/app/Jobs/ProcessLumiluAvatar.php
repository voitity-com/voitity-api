<?php

namespace App\Jobs;

use App\Classes\VideoAIService\VideoAIManager;
use App\Enums\LumiluAvatarStatus as Status;
use App\Support\Lumilu\Avatars;
use App\Support\Lumilu\Store;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

final class ProcessLumiluAvatar implements ShouldQueue
{
    use Queueable;

    public int $tries = 120;

    public int $timeout = 90;

    public function __construct(public readonly string $id) {}

    public function middleware(): array
    {
        return [(new WithoutOverlapping('lumilu-avatar:'.$this->id))->releaseAfter(10)->expireAfter(120)];
    }

    public function handle(Avatars $avatars, VideoAIManager $manager): void
    {
        $job = DB::table(Store::table('avatars'))->where('id', $this->id)->first();
        if (! $job || $job->status !== Status::Creating->value) {
            return;
        }
        if (now()->diffInSeconds($job->created_at, true) > 900) {
            $avatars->fail($this->id);

            return;
        }
        $client = $manager->driver('runway');
        if (! $job->provider_id) {
            $profile = json_decode($job->profile, true);
            $tag = config('videoai.drivers.runway.reference_image_tag', 'base_image');
            $prompt = 'Create one full-body original 3D animated-storybook child character based on @'.$tag.'. Preserve the reference face identity, skin tone, hair and features. Parent-selected '.$profile['age'].'-year-old '.$profile['gender'].' with '.$profile['size'].' stylized body proportions. Head to bare feet fully visible, cozy navy pajamas with cream piping and one golden star, warm smile, kind eyes, soft plush materials, cinematic family-film rendering. Centered on dark navy #111e38 with soft lavender and golden rim light. No text, watermark, book or furniture. Only one child. An illustration, not a photograph.';
            // Persist a start marker before the external call. Retried ambiguous requests must not bill twice.
            if ($job->error === 'PROVIDER_STARTING') {
                $avatars->fail($this->id);

                return;
            }
            DB::table(Store::table('avatars'))->where('id', $this->id)->update(['error' => 'PROVIDER_STARTING', 'updated_at' => now()]);
            $result = $client->createImage($avatars->disk()->temporaryUrl($job->photo_key, now()->addMinutes(15)), $prompt, '1080:1440');
            if ($result->isFailed() || ! $result->id) {
                $avatars->fail($this->id);

                return;
            }
            DB::table(Store::table('avatars'))->where('id', $this->id)->update(['provider_id' => $result->id, 'error' => null, 'updated_at' => now()]);
            $this->release(8);

            return;
        }
        $result = $client->getImage($job->provider_id);
        if ($result->isFailed()) {
            $avatars->fail($this->id);

            return;
        }
        if (! $result->isSuccessful()) {
            $this->release(8);

            return;
        }
        $url = $result->getOutputUrl();
        $host = parse_url($url ?? '', PHP_URL_HOST);
        if (parse_url($url ?? '', PHP_URL_SCHEME) !== 'https' || ! $host || ! preg_match('/\.(cloudfront\.net|runwayml\.com|runwayml-cdn\.com|runway\.com)$/D', $host)) {
            $avatars->fail($this->id);

            return;
        }
        $response = Http::timeout(35)->withOptions(['stream' => true, 'allow_redirects' => false])->get($url);
        if (! $response->successful()) {
            $avatars->fail($this->id);

            return;
        }
        $stream = $response->toPsrResponse()->getBody();
        try {
            $bytes = '';
            while (! $stream->eof() && strlen($bytes) <= 8 * 1024 * 1024) {
                $chunk = $stream->read(min(65536, 8 * 1024 * 1024 + 1 - strlen($bytes)));
                if ($chunk === '') {
                    break;
                }$bytes .= $chunk;
            }
        } finally {
            $stream->close();
        }
        $info = @getimagesizefromstring($bytes);
        if (! $info || max($info[0], $info[1]) > 4096 || strlen($bytes) > 8 * 1024 * 1024 || ! in_array($info['mime'], ['image/png', 'image/jpeg', 'image/webp'], true)) {
            $avatars->fail($this->id);

            return;
        }
        if ($info['mime'] === 'image/webp') {
            $decoded = @imagecreatefromstring($bytes);
            if (! $decoded) {
                $avatars->fail($this->id);

                return;
            }
            ob_start();
            imagepng($decoded);
            $bytes = ob_get_clean();
            imagedestroy($decoded);
            $info['mime'] = 'image/png';
        }
        // Hold the owner row across the short storage write so claim/delete cannot race this result.
        DB::transaction(function () use ($avatars, $bytes, $info) {
            $current = DB::table(Store::table('avatars'))->where('id', $this->id)->lockForUpdate()->first();
            if (! $current || $current->status !== Status::Creating->value) {
                return;
            }
            $key = 'lumilu/avatars/'.$this->id.'.'.(['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][$info['mime']]);
            $avatars->disk()->put($key, $bytes, ['visibility' => 'private', 'ContentType' => $info['mime']]);
            $avatars->disk()->delete($current->photo_key);
            DB::table(Store::table('avatars'))->where('id', $this->id)->update(['image_key' => $key, 'status' => Status::Succeeded->value, 'error' => null, 'updated_at' => now()]);
        });
    }

    public function failed(?Throwable $error): void
    {
        app(Avatars::class)->fail($this->id);
    }
}

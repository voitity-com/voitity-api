<?php

namespace Tests\Feature\Lumilu;

use App\Classes\LumiluCharacter\CharacterClient;
use App\Jobs\ProcessLumiluAvatar;
use App\Jobs\SendLumiluCode;
use App\Support\Lumilu\Avatars;
use App\Support\Lumilu\Store;
use Illuminate\Bus\UniqueLock;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

final class LumiluApiTest extends TestCase
{
    const BASE = '/api/v1/lumilu';

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake([SendLumiluCode::class, ProcessLumiluAvatar::class]);
        Http::preventStrayRequests();
        config(['filesystems.disks.lumilu.driver' => 'local', 'filesystems.disks.lumilu.root' => storage_path('framework/testing/lumilu'), 'videoai.drivers.runway.api_key' => 'test-key']);
        Storage::fake('lumilu')->buildTemporaryUrlsUsing(fn ($path, $expiration) => 'https://private.example.test/'.$path);
    }

    private function photo(): string
    {
        $image = imagecreatetruecolor(80, 80);
        imagefill($image, 0, 0, imagecolorallocate($image, 20, 30, 55));
        ob_start();
        imagepng($image);
        $bytes = ob_get_clean();
        imagedestroy($image);

        return $bytes;
    }

    private function processAvatar(string $id, Avatars $service, CharacterClient $client): void
    {
        // CallQueuedHandler releases this lock before handle in a real worker.
        $job = new ProcessLumiluAvatar($id);
        app(UniqueLock::class)->release($job);
        $job->handle($service, $client);
    }

    private function body(): array
    {
        return ['name' => 'Luna', 'age' => 5, 'size' => 'small', 'gender' => 'girl', 'consent' => true, 'requestId' => (string) Str::uuid(), 'photo' => base64_encode($this->photo())];
    }

    private function guest(): string
    {
        return $this->postJson(self::BASE.'/session')->assertOk()->json('guestToken');
    }

    private function family(string $email = 'parent@example.test'): array
    {
        $this->postJson(self::BASE.'/auth/register', ['email' => $email, 'adultName' => 'Adult', 'password' => 'Local-test-2026!'])->assertOk();
        $code = '';
        Queue::assertPushed(SendLumiluCode::class, function ($job) use ($email, &$code) {
            if ($job->email !== $email) {
                return false;
            }$code = $job->code;

            return true;
        });
        $this->postJson(self::BASE.'/auth/login', ['email' => $email, 'password' => 'Local-test-2026!'])->assertStatus(409)->assertJsonPath('error', 'VERIFICATION_REQUIRED');
        $this->postJson(self::BASE.'/auth/verify', ['email' => $email, 'code' => $code])->assertOk();

        return $this->postJson(self::BASE.'/auth/login', ['email' => $email, 'password' => 'Local-test-2026!'])->assertOk()->json();
    }

    public function test_accounts_verify_rotate_reset_and_keep_all_identity_data_separate(): void
    {
        $auth = $this->family();
        $this->assertDatabaseCount('users', 0);
        $family = DB::table(Store::table('families'))->first();
        $this->assertTrue(Hash::check('Local-test-2026!', $family->password));
        $this->getJson(self::BASE.'/profile', ['Authorization' => 'Bearer '.$auth['accessToken']])->assertOk();
        $renewed = $this->postJson(self::BASE.'/auth/refresh', ['refreshToken' => $auth['refreshToken']])->assertOk()->json();
        $this->assertNotSame($auth['refreshToken'], $renewed['refreshToken']);
        $this->postJson(self::BASE.'/auth/refresh', ['refreshToken' => $auth['refreshToken']])->assertUnauthorized();
        $this->postJson(self::BASE.'/auth/forgot', ['email' => 'parent@example.test'])->assertOk();
        $code = '';
        Queue::assertPushed(SendLumiluCode::class, function ($job) use (&$code) {
            if ($job->purpose !== 'reset') {
                return false;
            }$code = $job->code;

            return true;
        });
        $this->postJson(self::BASE.'/auth/reset', ['email' => 'parent@example.test', 'code' => $code, 'password' => 'Changed-test-2026!'])->assertOk();
        $this->getJson(self::BASE.'/profile', ['Authorization' => 'Bearer '.$renewed['accessToken']])->assertUnauthorized();
        $this->postJson(self::BASE.'/auth/login', ['email' => 'parent@example.test', 'password' => 'Changed-test-2026!'])->assertOk();
    }

    public function test_guest_privacy_validation_and_idempotence(): void
    {
        $token = $this->guest();
        $headers = ['X-Lumilu-Guest' => $token];
        $this->getJson(self::BASE.'/profile', ['Authorization' => 'Bearer foreign-bigmelo-token'])->assertUnauthorized();
        $this->postJson(self::BASE.'/avatars', array_replace($this->body(), ['consent' => false]), $headers)->assertStatus(400);
        $this->postJson(self::BASE.'/avatars', array_replace($this->body(), ['photo' => 'invalid']), $headers)->assertStatus(400);
        $body = $this->body();
        $id = $this->postJson(self::BASE.'/avatars', $body, $headers)->assertOk()->json('id');
        $this->postJson(self::BASE.'/avatars', $body, $headers)->assertOk()->assertJsonPath('id', $id);
        $this->postJson(self::BASE.'/avatars', $this->body(), $headers)->assertStatus(409)->assertJsonPath('error', 'AVATAR_IN_PROGRESS');
        $this->postJson(self::BASE.'/avatars', array_replace($body, ['age' => 6]), $headers)->assertStatus(409)->assertJsonPath('error', 'REQUEST_CONFLICT');
        Queue::assertPushed(ProcessLumiluAvatar::class, 1);
        Queue::assertPushed(ProcessLumiluAvatar::class, fn ($job) => $job->queue === config('queue.workloads.media'));
        $other = $this->guest();
        $this->getJson(self::BASE.'/avatars/'.$id, ['X-Lumilu-Guest' => $other])->assertNotFound();
        $this->assertDatabaseMissing(Store::table('sessions'), ['token_hash' => $token]);
        $this->deleteJson(self::BASE.'/account', [], $headers)->assertUnauthorized();
    }

    public function test_provider_job_uses_existing_adapter_and_deletes_private_original(): void
    {
        $token = $this->guest();
        $id = $this->postJson(self::BASE.'/avatars', $this->body(), ['X-Lumilu-Guest' => $token])->assertOk()->json('id');
        Http::fake(['api.dev.runwayml.com/v1/text_to_image' => Http::response(['id' => 'provider-123', 'status' => 'PENDING']),
            'api.dev.runwayml.com/v1/tasks/provider-123' => Http::response(['id' => 'provider-123', 'status' => 'SUCCEEDED', 'output' => ['https://sample.cloudfront.net/avatar.png']]),
            'sample.cloudfront.net/avatar.png' => Http::response($this->photo(), 200, ['Content-Type' => 'image/png'])]);
        DB::table(Store::table('avatars'))->where('id', $id)->update(['error' => 'PROVIDER_STARTING']);
        $this->getJson(self::BASE.'/avatars/'.$id, ['X-Lumilu-Guest' => $token])->assertOk()->assertJsonPath('status', 'CREATING')->assertJsonPath('error', '');
        DB::table(Store::table('avatars'))->where('id', $id)->update(['error' => null]);
        $service = app(Avatars::class);
        $client = app(CharacterClient::class);
        $this->processAvatar($id, $service, $client);
        $this->processAvatar($id, $service, $client);
        $job = DB::table(Store::table('avatars'))->where('id', $id)->first();
        $this->assertSame('SUCCEEDED', $job->status);
        Storage::disk('lumilu')->assertMissing($job->photo_key);
        Storage::disk('lumilu')->assertExists($job->image_key);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/text_to_image') && ! str_contains($r['promptText'], 'Luna') && $r['ratio'] === '1440:1920' && str_contains($r['promptText'], '@base_image') && $r['referenceImages'][0]['uri'] === 'https://private.example.test/'.$job->photo_key && str_contains($r['promptText'], 'Preserve recognizable skin tone'));
        $this->getJson(self::BASE.'/avatars/'.$id, ['X-Lumilu-Guest' => $token])->assertOk()->assertJsonStructure(['imageUrl']);
    }

    public function test_new_request_after_completion_uses_new_photo_instead_of_old_avatar(): void
    {
        $headers = ['X-Lumilu-Guest' => $this->guest()];
        $body = $this->body();
        $old = $this->postJson(self::BASE.'/avatars', $body, $headers)->assertOk()->json('id');
        DB::table(Store::table('avatars'))->where('id', $old)->update(['status' => 'SUCCEEDED', 'image_key' => 'lumilu/avatars/old.png', 'created_at' => now()->subMinute()]);
        $this->postJson(self::BASE.'/avatars', $body, $headers)->assertOk()->assertJsonPath('id', $old);
        $newBody = array_replace($this->body(), ['name' => 'Sol', 'age' => 7]);
        $new = $this->postJson(self::BASE.'/avatars', $newBody, $headers)->assertOk()->assertJsonPath('status', 'CREATING')->assertJsonMissingPath('imageUrl')->json('id');
        $this->assertNotSame($old, $new);
        $this->getJson(self::BASE.'/profile', $headers)->assertOk()->assertJsonPath('id', $new);
        $this->postJson(self::BASE.'/avatars', $newBody, $headers)->assertOk()->assertJsonPath('id', $new);
        Queue::assertPushed(ProcessLumiluAvatar::class, 2);
        $auth = $this->family();
        $this->postJson(self::BASE.'/claim', ['guestToken' => $headers['X-Lumilu-Guest']], ['Authorization' => 'Bearer '.$auth['accessToken']])->assertOk()->assertJsonPath('id', $new);
        $this->assertSame(2, DB::table(Store::table('avatars'))->where('owner', 'family:'.DB::table(Store::table('families'))->first()->id)->count());
    }

    public function test_claim_profile_delete_and_owner_isolation(): void
    {
        $token = $this->guest();
        $id = $this->postJson(self::BASE.'/avatars', $this->body(), ['X-Lumilu-Guest' => $token])->assertOk()->json('id');
        $auth = $this->family();
        $headers = ['Authorization' => 'Bearer '.$auth['accessToken']];
        $this->postJson(self::BASE.'/claim', ['guestToken' => $token], $headers)->assertOk()->assertJsonPath('id', $id);
        $this->getJson(self::BASE.'/profile', ['X-Lumilu-Guest' => $token])->assertUnauthorized();
        $this->putJson(self::BASE.'/profile', ['name' => 'Sol', 'age' => 6, 'size' => 'large', 'gender' => 'boy'], $headers)->assertOk()->assertJsonPath('profile.name', 'Sol');
        $second = $this->family('other@example.test');
        $this->getJson(self::BASE.'/avatars/'.$id, ['Authorization' => 'Bearer '.$second['accessToken']])->assertNotFound();
        $this->deleteJson(self::BASE.'/account', [], $headers)->assertOk();
        $this->assertDatabaseMissing(Store::table('avatars'), ['id' => $id]);
        $this->getJson(self::BASE.'/profile', $headers)->assertUnauthorized();
        $this->assertDatabaseCount(Store::table('families'), 1);
    }

    public function test_quota_is_atomic_and_no_billing_or_stories_exist(): void
    {
        Store::reserve('fixture', 1);
        try {
            Store::reserve('fixture', 1);
            $this->fail('Quota was bypassed');
        } catch (HttpResponseException $e) {
            $this->assertSame(429, $e->getResponse()->getStatusCode());
        }
        $this->getJson(self::BASE.'/health')->assertOk()->assertJsonPath('storiesPlayable', false)->assertJsonPath('subscriptionsEnabled', false);
    }

    public function test_pending_job_is_discoverable_and_a_lost_post_can_recover_even_failure(): void
    {
        $headers = ['X-Lumilu-Guest' => $this->guest()];
        $id = $this->postJson(self::BASE.'/avatars', $this->body(), $headers)->assertOk()->assertJsonPath('phase', 'QUEUED')->json('id');
        $this->postJson(self::BASE.'/avatars', $this->body(), $headers)->assertStatus(409)->assertJsonPath('id', $id)->assertJsonPath('status', 'CREATING');
        $this->getJson(self::BASE.'/avatars/latest', $headers)->assertOk()->assertJsonPath('id', $id);
        app(Avatars::class)->fail($id);
        $this->getJson(self::BASE.'/avatars/latest', $headers)->assertOk()->assertJsonPath('id', $id)->assertJsonPath('status', 'FAILED')->assertJsonPath('error', 'GENERATION_FAILED')->assertJsonMissingPath('imageUrl');
        $this->getJson(self::BASE.'/avatars/latest', ['X-Lumilu-Guest' => $this->guest()])->assertOk()->assertJsonPath('status', 'empty')->assertJsonMissingPath('id');
        Queue::assertPushed(ProcessLumiluAvatar::class, 1);
    }

    public function test_internal_output_failure_retries_once_and_preserves_original_until_terminal(): void
    {
        $headers = ['X-Lumilu-Guest' => $this->guest()];
        $id = $this->postJson(self::BASE.'/avatars', $this->body(), $headers)->assertOk()->json('id');
        Http::fake(['api.dev.runwayml.com/v1/text_to_image' => Http::sequence()->push(['id' => 'attempt-1'])->push(['id' => 'attempt-2']),
            'api.dev.runwayml.com/v1/tasks/*' => Http::response(['status' => 'FAILED', 'failureCode' => 'INTERNAL.BAD_OUTPUT.CODE01'])]);
        $service = app(Avatars::class);
        $client = app(CharacterClient::class);
        foreach (range(1, 3) as $step) {
            $this->processAvatar($id, $service, $client);
        }
        $job = DB::table(Store::table('avatars'))->where('id', $id)->first();
        $this->assertSame(2, $job->provider_attempts);
        $this->assertSame('CREATING', $job->status);
        Storage::disk('lumilu')->assertExists($job->photo_key);
        $this->getJson(self::BASE.'/avatars/'.$id, $headers)->assertOk()->assertJsonPath('phase', 'RETRYING')->assertJsonPath('error', '');
        $this->processAvatar($id, $service, $client);
        $this->getJson(self::BASE.'/avatars/'.$id, $headers)->assertOk()->assertJsonPath('status', 'FAILED');
        $this->processAvatar($id, $service, $client);
        Storage::disk('lumilu')->assertMissing($job->photo_key);
        Http::assertSentCount(4);
        Queue::assertPushed(ProcessLumiluAvatar::class, 4);
        Queue::assertPushed(ProcessLumiluAvatar::class, fn ($job) => $job->id === $id && $job->delay === 3);
    }

    public function test_stale_queued_job_ends_in_visible_timeout_without_provider_or_original(): void
    {
        $headers = ['X-Lumilu-Guest' => $this->guest()];
        $id = $this->postJson(self::BASE.'/avatars', $this->body(), $headers)->assertOk()->json('id');
        $job = DB::table(Store::table('avatars'))->where('id', $id)->first();
        DB::table(Store::table('avatars'))->where('id', $id)->update(['created_at' => now()->subMinutes(16)]);
        $this->getJson(self::BASE.'/avatars/'.$id, $headers)->assertOk()->assertJsonPath('status', 'FAILED')->assertJsonPath('error', 'GENERATION_TIMEOUT');
        Storage::disk('lumilu')->assertMissing($job->photo_key);
        Http::assertNothingSent();
    }

    public function test_families_behind_same_load_balancer_do_not_share_ip_quota(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '172.31.6.26']);
        $one = ['X-Forwarded-For' => '198.51.100.41'];
        for ($i = 0; $i < 5; $i++) {
            $token = $this->postJson(self::BASE.'/session', [], $one)->assertOk()->json('guestToken');
            $this->postJson(self::BASE.'/avatars', $this->body(), $one + ['X-Lumilu-Guest' => $token])->assertOk();
        }
        $token = $this->postJson(self::BASE.'/session', [], $one)->assertOk()->json('guestToken');
        $body = $this->body();
        $this->postJson(self::BASE.'/avatars', $body, $one + ['X-Lumilu-Guest' => $token])->assertStatus(429);
        $this->postJson(self::BASE.'/avatars', $body, ['X-Forwarded-For' => '198.51.100.42', 'X-Lumilu-Guest' => $token])->assertOk();
        Queue::assertPushed(ProcessLumiluAvatar::class, 6);
    }

    public function test_polling_throttle_is_per_client_and_rejects_excess_requests(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '172.31.6.26']);
        for ($i = 0; $i < 120; $i++) {
            $this->getJson(self::BASE.'/health', ['X-Forwarded-For' => '198.51.100.51'])->assertOk();
        }
        $this->getJson(self::BASE.'/health', ['X-Forwarded-For' => '198.51.100.51'])->assertStatus(429);
        $this->getJson(self::BASE.'/health', ['X-Forwarded-For' => '198.51.100.52'])->assertOk();
    }

    public function test_long_generation_uses_fresh_deliveries_without_releasing_sqs_message(): void
    {
        $headers = ['X-Lumilu-Guest' => $this->guest()];
        $id = $this->postJson(self::BASE.'/avatars', $this->body(), $headers)->assertOk()->json('id');
        $checks = 0;
        $bytes = $this->photo();
        Http::fake(function ($request) use (&$checks, $bytes) {
            if (str_ends_with($request->url(), '/text_to_image')) {
                return Http::response(['id' => 'long-task']);
            }
            if (str_ends_with($request->url(), '/tasks/long-task')) {
                $checks++;
                if ($checks === 1) {
                    return Http::response(['error' => 'temporarily unavailable'], 503);
                }

                return Http::response($checks <= 30 ? ['status' => 'RUNNING'] : ['status' => 'SUCCEEDED', 'output' => ['https://sample.cloudfront.net/final.png']]);
            }

            return Http::response($bytes, 200, ['Content-Type' => 'image/png']);
        });
        $service = app(Avatars::class);
        $client = app(CharacterClient::class);
        $this->processAvatar($id, $service, $client);
        for ($i = 0; $i < 30; $i++) {
            $job = new ProcessLumiluAvatar($id);
            app(UniqueLock::class)->release($job);
            $delivery = \Mockery::mock(Job::class);
            $delivery->shouldNotReceive('release');
            $job->setJob($delivery);
            $job->handle($service, $client);
        }
        Queue::assertPushed(ProcessLumiluAvatar::class, 32);
        $this->getJson(self::BASE.'/avatars/'.$id, $headers)->assertOk()->assertJsonPath('status', 'CREATING');
        $this->processAvatar($id, $service, $client);
        $this->getJson(self::BASE.'/avatars/'.$id, $headers)->assertOk()->assertJsonPath('status', 'SUCCEEDED');
        $this->assertSame(1, DB::table(Store::table('avatars'))->where('id', $id)->value('provider_attempts'));
        Queue::assertPushed(ProcessLumiluAvatar::class, fn ($job) => $job->id === $id && $job->delay === 3 && $job->queue === config('queue.workloads.media'));
    }
}

<?php

namespace Tests\Unit\Classes\LumiluCharacter;

use App\Classes\LumiluCharacter\CharacterClient;
use App\Classes\LumiluCharacter\CharacterImage;
use App\Classes\LumiluCharacter\CharacterManager;
use App\Classes\LumiluCharacter\CharacterPrompt;
use App\Classes\LumiluCharacter\Runway\RunwayCharacterClient;
use App\Classes\VideoAIService\AiImage;
use App\Classes\VideoAIService\VideoAIClient;
use App\Classes\VideoAIService\VideoAIManager;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

final class CharacterAdapterTest extends TestCase
{
    public function test_binding_default_and_custom_drivers(): void
    {
        config(['videoai.drivers.runway.api_key' => 'test-key']);
        $manager = app(CharacterManager::class);
        $this->assertInstanceOf(RunwayCharacterClient::class, app(CharacterClient::class));
        $this->assertSame('runway', $manager->getDefaultDriver());
        $custom = Mockery::mock(CharacterClient::class);
        $manager->extend('fixture', fn () => $custom);
        $this->assertSame($custom, $manager->driver('fixture'));
    }

    public function test_prompt_keeps_reference_identity_and_never_includes_private_name(): void
    {
        $client = Mockery::mock(VideoAIClient::class);
        $result = new AiImage(id: 'new-character', status: 'pending');
        $client->shouldReceive('createImage')->once()->with('https://private.test/exact-upload.jpg', Mockery::on(fn ($prompt) => str_contains($prompt, '@source_child') && str_contains($prompt, 'sole identity reference') && str_contains($prompt, 'skin tone') && ! str_contains($prompt, 'SensitiveName')), '1440:1920')->andReturn($result);
        $client->shouldReceive('getImage')->once()->with('new-character')->andReturn($result);
        config(['videoai.drivers.runway.reference_image_tag' => 'source_child']);
        $adapter = new RunwayCharacterClient($client, new CharacterPrompt);
        $created = $adapter->create('https://private.test/exact-upload.jpg', ['name' => 'SensitiveName', 'age' => 6, 'gender' => 'girl', 'size' => 'small']);
        $this->assertInstanceOf(CharacterImage::class, $created);
        $this->assertSame('new-character', $created->id);
        $this->assertTrue($adapter->get('new-character')->isPending());
    }

    public function test_prompt_fits_runway_contract_for_every_supported_profile(): void
    {
        $builder = new CharacterPrompt;
        foreach (range(1, 12) as $age) {
            foreach (['small', 'medium', 'large'] as $size) {
                foreach (['boy', 'girl'] as $gender) {
                    $prompt = $builder->build(compact('age', 'size', 'gender'), 'reference_child1');
                    $this->assertLessThanOrEqual(1000, strlen($prompt));
                    $this->assertStringContainsString('@reference_child1', $prompt);
                }
            }
        }
    }

    public function test_provider_errors_remain_normalized_and_private(): void
    {
        config(['videoai.drivers.runway.api_key' => 'test-key']);
        Http::preventStrayRequests();
        Http::fake(['api.dev.runwayml.com/*' => Http::response(['error' => 'provider unavailable'], 503)]);
        $result = app(CharacterClient::class)->create('https://private.test/selected.jpg', ['age' => 5, 'gender' => 'boy', 'size' => 'medium']);
        $this->assertTrue($result->isFailed());
        $this->assertNull($result->getOutputUrl());
    }

    public function test_query_transport_failure_does_not_destroy_running_task(): void
    {
        $images = Mockery::mock(VideoAIClient::class);
        $images->shouldReceive('getImage')->once()->with('existing-task')->andReturn(new AiImage(id: 'existing-task', status: 'error', response: ['error' => 'network timeout']));
        $result = (new RunwayCharacterClient($images, new CharacterPrompt))->get('existing-task');
        $this->assertTrue($result->isPending());
        $this->assertSame('existing-task', $result->id);
        $this->assertFalse($result->retryable);
        $this->assertSame([], $result->response);
    }

    public function test_lumilu_photo_model_does_not_change_bigmelo_model(): void
    {
        config(['videoai.drivers.runway.api_key' => 'test-key', 'videoai.drivers.runway.image_model' => 'gen4_image']);
        Http::preventStrayRequests();
        Http::fake(['api.dev.runwayml.com/*' => Http::response(['id' => 'task'])]);
        app(CharacterClient::class)->create('https://private.test/child.jpg', ['age' => 6, 'gender' => 'boy', 'size' => 'medium']);
        app(VideoAIManager::class)->driver('runway')->createImage('https://private.test/other.jpg', 'Other product');
        Http::assertSent(fn ($r) => $r['model'] === 'gpt_image_2' && $r['ratio'] === '1440:1920' && $r['referenceImages'][0]['uri'] === 'https://private.test/child.jpg');
        Http::assertSent(fn ($r) => $r['model'] === 'gen4_image' && $r['referenceImages'][0]['uri'] === 'https://private.test/other.jpg');
        $this->assertSame('gen4_image', config('videoai.drivers.runway.image_model'));
    }

    public function test_only_internal_output_failures_allow_another_generation(): void
    {
        foreach (['INTERNAL.BAD_OUTPUT.CODE01' => true, 'SAFETY.INPUT.IMAGE' => false, 'SAFETY.OUTPUT' => false, 'INPUT_PREPROCESSING.IMAGE' => false] as $code => $retryable) {
            $images = Mockery::mock(VideoAIClient::class);
            $images->shouldReceive('getImage')->once()->andReturn(new AiImage(status: 'failed', response: ['status' => 'FAILED', 'failureCode' => $code]));
            $result = (new RunwayCharacterClient($images, new CharacterPrompt))->get('task');
            $this->assertTrue($result->isFailed());
            $this->assertSame($retryable, $result->retryable);
            $this->assertSame(str_starts_with($code, 'SAFETY.') ? 'PHOTO_NOT_ACCEPTED' : 'GENERATION_FAILED', $result->errorCode);
            $this->assertSame([], $result->response);
        }
    }
}

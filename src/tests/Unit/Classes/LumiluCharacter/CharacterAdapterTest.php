<?php

namespace Tests\Unit\Classes\LumiluCharacter;

use App\Classes\LumiluCharacter\CharacterClient;
use App\Classes\LumiluCharacter\CharacterManager;
use App\Classes\LumiluCharacter\CharacterPrompt;
use App\Classes\LumiluCharacter\Runway\RunwayCharacterClient;
use App\Classes\VideoAIService\AiImage;
use App\Classes\VideoAIService\VideoAIClient;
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
        $client->shouldReceive('createImage')->once()->with('https://private.test/exact-upload.jpg', Mockery::on(fn ($prompt) => str_contains($prompt, '@source_child') && str_contains($prompt, 'sole identity reference') && str_contains($prompt, 'skin tone') && ! str_contains($prompt, 'SensitiveName')), '1080:1440')->andReturn($result);
        $client->shouldReceive('getImage')->once()->with('new-character')->andReturn($result);
        config(['videoai.drivers.runway.reference_image_tag' => 'source_child']);
        $adapter = new RunwayCharacterClient($client, new CharacterPrompt);
        $this->assertSame($result, $adapter->create('https://private.test/exact-upload.jpg', ['name' => 'SensitiveName', 'age' => 6, 'gender' => 'girl', 'size' => 'small']));
        $this->assertSame($result, $adapter->get('new-character'));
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
}

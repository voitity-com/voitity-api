<?php

namespace Tests\Feature;

use App\Jobs\SendMySalmoMail;
use App\Support\MySalmo\Storage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class MySalmoApiTest extends TestCase
{
    private const BASE = '/api/v1/mysalmo';

    public function test_daily_reference_matches_in_both_languages_and_random_opens_a_real_verse(): void
    {
        $this->travelTo(Carbon::parse('2026-12-16 12:00:00', 'America/Bogota'));
        $es = $this->getJson(self::BASE.'/daily?lang=es')->assertOk()->assertJsonPath('data.reference', '1');
        $en = $this->getJson(self::BASE.'/daily?lang=en')->assertOk()->assertJsonPath('data.psalm', $es->json('data.psalm'));
        $this->assertSame('2026-12-16', $en->json('data.date'));
        $this->assertNotSame($en->json('data.text'), $es->json('data.text'));

        $verse = $this->getJson(self::BASE.'/random?lang=es')->assertOk()->json('data');
        $chapter = $this->getJson(self::BASE.'/psalms/'.$verse['psalm'].'?lang=es')->assertOk()->json('data.verses');
        $this->assertContains($verse, $chapter);
    }

    public function test_catalog_is_bounded_paginated_and_searches_references_and_accents(): void
    {
        $this->getJson(self::BASE.'/psalms')->assertOk()->assertJsonCount(20, 'data')->assertJsonPath('meta.total', 150);
        $this->getJson(self::BASE.'/psalms?page=2&per_page=12')->assertOk()
            ->assertJsonPath('data.0.psalm', 13)->assertJsonPath('meta.last_page', 13);
        $this->getJson(self::BASE.'/psalms?q=Salmo%2023%3A4')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.match.verse', 4);
        $this->getJson(self::BASE.'/psalms?q=corazon')->assertOk()->assertJsonStructure(['data' => [['match' => ['verse']]]]);
        $this->getJson(self::BASE.'/psalms?per_page=31')->assertUnprocessable();
        $this->getJson(self::BASE.'/psalms/151')->assertNotFound();
    }

    public function test_accounts_and_favorites_are_private_and_revoke_sessions(): void
    {
        $this->withCredentials();
        $this->getJson(self::BASE.'/favorites')->assertUnauthorized();
        $this->putJson(self::BASE.'/favorites/23', [], ['Origin' => 'https://other.example'])->assertForbidden();
        foreach (range(1, 21) as $_) {
            $this->getJson(self::BASE.'/daily')->assertOk();
        }
        $first = $this->register('first@example.test');
        $second = $this->register('second@example.test');

        $this->withUnencryptedCookie(Storage::COOKIE, $first)
            ->putJson(self::BASE.'/favorites/23')->assertOk()->assertJsonPath('data.saved', true);
        $this->withUnencryptedCookie(Storage::COOKIE, $first)
            ->putJson(self::BASE.'/favorites/23')->assertOk();
        $this->withUnencryptedCookie(Storage::COOKIE, $second)
            ->getJson(self::BASE.'/favorites?per_page=1')->assertOk()->assertJsonCount(0, 'data');
        $this->withUnencryptedCookie(Storage::COOKIE, $first)
            ->getJson(self::BASE.'/favorites?per_page=1')->assertOk()->assertJsonCount(1, 'data')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->withUnencryptedCookie(Storage::COOKIE, $second)
            ->deleteJson(self::BASE.'/favorites/23')->assertOk();
        $this->withUnencryptedCookie(Storage::COOKIE, $first)
            ->getJson(self::BASE.'/favorites/23')->assertOk()->assertJsonPath('data.saved', true);
        $this->withUnencryptedCookie(Storage::COOKIE, $first)->postJson(self::BASE.'/auth/logout')->assertOk();
        $this->withUnencryptedCookie(Storage::COOKIE, $first)->getJson(self::BASE.'/auth/me')->assertUnauthorized();

        $this->postJson(self::BASE.'/auth/login', ['email' => 'first@example.test', 'password' => 'not-the-password'])->assertUnauthorized();
        $this->postJson(self::BASE.'/auth/login', ['email' => 'first@example.test', 'password' => 'local-test-secret-2026'])
            ->assertOk()->assertJsonPath('data.email', 'first@example.test');
        $hash = DB::table(Storage::table('accounts'))->where('email', 'first@example.test')->value('password');
        $this->assertTrue(Hash::check('local-test-secret-2026', $hash));
    }

    public function test_session_cookies_are_host_only_with_a_shared_cookie_domain_configured(): void
    {
        $this->app->make('cookie')->setDefaultPathAndDomain('/', '.bigmelo.com');
        $this->withCredentials();
        $attributes = [
            'name' => '  Test Reader  ',
            'email' => 'Reader@Example.Test',
            'country' => 'co',
            'phone' => '+573005551010',
            'password' => 'local-test-secret-2026',
        ];

        $registered = $this->postJson(self::BASE.'/auth/register', $attributes)->assertCreated();
        $id = $registered->json('data.id');
        $cookie = $registered->getCookie(Storage::COOKIE, false);
        $this->assertNotNull($cookie);
        $this->assertNull($cookie->getDomain());
        $this->assertSame('/api/v1/mysalmo', $cookie->getPath());
        $this->assertSame('strict', $cookie->getSameSite());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertDatabaseHas(Storage::table('accounts'), [
            'id' => $id,
            'name' => 'Test Reader',
            'email' => 'reader@example.test',
            'country' => 'CO',
            'phone' => '+573005551010',
        ]);

        $this->withUnencryptedCookie(Storage::COOKIE, $cookie->getValue())
            ->getJson(self::BASE.'/auth/me')->assertOk()->assertJsonPath('data.id', $id);
        $loggedOut = $this->postJson(self::BASE.'/auth/logout')->assertOk()->getCookie(Storage::COOKIE, false);
        $this->assertNotNull($loggedOut);
        $this->assertNull($loggedOut->getDomain());
        $this->assertTrue($loggedOut->isCleared());
        $this->getJson(self::BASE.'/auth/me')->assertUnauthorized();

        $loggedIn = $this->postJson(self::BASE.'/auth/login', [
            'email' => $attributes['email'], 'password' => $attributes['password'],
        ])->assertOk()->assertJsonPath('data.id', $id)->getCookie(Storage::COOKIE, false);
        $this->assertNotNull($loggedIn);
        $this->assertNull($loggedIn->getDomain());
        $this->withUnencryptedCookie(Storage::COOKIE, $loggedIn->getValue())
            ->getJson(self::BASE.'/auth/me')->assertOk()->assertJsonPath('data.id', $id);
    }

    public function test_mobile_sessions_and_one_time_recovery_use_the_existing_account(): void
    {
        Queue::fake([SendMySalmoMail::class]);
        $attributes = ['name' => 'Reader', 'email' => 'mobile@example.test', 'country' => 'CO',
            'phone' => '+573005551010', 'password' => 'mobile-original-2026', 'lang' => 'en'];
        $token = $this->postJson(self::BASE.'/auth/mobile/register', $attributes)
            ->assertCreated()->assertCookieMissing(Storage::COOKIE)->json('token');
        $this->assertIsString($token);
        Queue::assertPushed(SendMySalmoMail::class, fn ($job) => $job->email === $attributes['email'] && $job->resetToken === null && $job->language === 'en');
        $headers = ['Authorization' => 'Bearer '.$token];
        $this->putJson(self::BASE.'/favorites/23', [], $headers)->assertOk();
        $this->postJson(self::BASE.'/auth/password/forgot', ['email' => 'unknown@example.test'])->assertAccepted();
        $this->postJson(self::BASE.'/auth/password/forgot', ['email' => $attributes['email']])->assertAccepted();
        $queued = Queue::pushed(SendMySalmoMail::class, fn ($job) => $job->resetToken !== null);
        $this->assertCount(1, $queued);
        $reset = ['token' => $queued->first()->resetToken, 'password' => 'new-password-2026', 'password_confirmation' => 'new-password-2026'];
        $this->postJson(self::BASE.'/auth/password/reset', $reset)->assertOk();
        $this->postJson(self::BASE.'/auth/password/reset', $reset)->assertUnprocessable();
        $this->getJson(self::BASE.'/auth/me', $headers)->assertUnauthorized();
        $updatedToken = $this->postJson(self::BASE.'/auth/mobile/login', ['email' => $attributes['email'], 'password' => $reset['password']])
            ->assertOk()->json('token');
        $updated = ['Authorization' => 'Bearer '.$updatedToken];
        $this->getJson(self::BASE.'/favorites/23', $updated)->assertOk()->assertJsonPath('data.saved', true);
        $change = ['current_password' => 'wrong-current', 'password' => 'another-password', 'password_confirmation' => 'another-password'];
        $this->postJson(self::BASE.'/auth/password/change', $change, $updated)->assertUnprocessable();
        $this->postJson(self::BASE.'/auth/password/change', [...$change, 'current_password' => $reset['password']], $updated)->assertOk();
        $this->getJson(self::BASE.'/auth/me', $updated)->assertOk();
    }

    public function test_verse_favorites_are_private_and_independent_from_psalms_and_editions(): void
    {
        $this->withCredentials();
        $base = self::BASE.'/favorites/verses';
        $this->getJson($base)->assertUnauthorized();
        $reader = $this->register('verse-reader@example.test');
        $other = $this->register('verse-other@example.test');

        $this->withUnencryptedCookie(Storage::COOKIE, $reader);
        $this->putJson(self::BASE.'/favorites/74')->assertOk();
        $this->putJson($base.'/es/74/14')->assertOk()->assertJsonPath('data.verse', 13);
        $this->putJson($base.'/es/74/13')->assertOk();
        $this->putJson($base.'/en/23/1')->assertOk();
        $this->getJson($base.'?per_page=1&page=2')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 2)->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson($base)->assertOk()->assertJsonFragment(['language' => 'es', 'reference' => '13-14']);
        $this->putJson($base.'/es/74/176')->assertNotFound();
        $this->putJson($base.'/de/74/13')->assertNotFound();

        $this->withUnencryptedCookie(Storage::COOKIE, $other)->getJson($base)->assertOk()->assertJsonCount(0, 'data');
        $this->deleteJson($base.'/es/74/13')->assertOk();

        $this->withUnencryptedCookie(Storage::COOKIE, $reader);
        $this->getJson($base.'/es/74/14')->assertOk()->assertJsonPath('data.saved', true);
        $this->deleteJson($base.'/es/74/14')->assertOk()->assertJsonPath('data.saved', false);
        $this->getJson($base)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.language', 'en');
        $this->getJson(self::BASE.'/favorites/74')->assertOk()->assertJsonPath('data.saved', true);
    }

    public function test_account_deletion_requires_its_password_and_removes_only_its_private_data(): void
    {
        Queue::fake([SendMySalmoMail::class]);
        $attributes = ['name' => 'Reader', 'email' => 'delete-reader@example.test', 'country' => 'CO',
            'phone' => '+573005551010', 'password' => 'delete-original-2026'];
        $this->deleteJson(self::BASE.'/auth/account', ['current_password' => $attributes['password']])->assertUnauthorized();
        $created = $this->postJson(self::BASE.'/auth/mobile/register', $attributes)->assertCreated();
        $id = $created->json('data.id');
        $headers = ['Authorization' => 'Bearer '.$created->json('token')];
        $other = $this->postJson(self::BASE.'/auth/mobile/register', [...$attributes, 'email' => 'delete-other@example.test'])->assertCreated();
        $otherHeaders = ['Authorization' => 'Bearer '.$other->json('token')];
        $this->putJson(self::BASE.'/favorites/23', [], $headers)->assertOk();
        $this->putJson(self::BASE.'/favorites/verses/es/23/1', [], $headers)->assertOk();
        $this->putJson(self::BASE.'/favorites/23', [], $otherHeaders)->assertOk();
        $this->postJson(self::BASE.'/auth/password/forgot', ['email' => $attributes['email']])->assertAccepted();
        $second = $this->postJson(self::BASE.'/auth/mobile/login', ['email' => $attributes['email'], 'password' => $attributes['password']])->assertOk();
        $this->deleteJson(self::BASE.'/auth/account', ['current_password' => 'wrong-password'], $headers)->assertUnprocessable();
        $this->assertDatabaseHas(Storage::table('accounts'), ['id' => $id]);
        $this->deleteJson(self::BASE.'/auth/account', ['current_password' => $attributes['password'], 'account_id' => $other->json('data.id')], $headers)
            ->assertOk()->assertCookieMissing(Storage::COOKIE);
        foreach (['accounts' => 'id', 'sessions' => 'account_id', 'favorites' => 'account_id', 'verse_favorites' => 'account_id', 'password_resets' => 'account_id'] as $table => $column) {
            $this->assertDatabaseMissing(Storage::table($table), [$column => $id]);
        }
        $this->getJson(self::BASE.'/auth/me', ['Authorization' => 'Bearer '.$second->json('token')])->assertUnauthorized();
        $this->getJson(self::BASE.'/auth/me', $headers)->assertUnauthorized();
        $this->getJson(self::BASE.'/favorites/23', $otherHeaders)->assertOk()->assertJsonPath('data.saved', true);
    }

    public function test_browser_account_deletion_clears_the_host_only_session_cookie(): void
    {
        Queue::fake([SendMySalmoMail::class]);
        $this->withCredentials();
        $token = $this->register('delete-browser@example.test');
        $this->withUnencryptedCookie(Storage::COOKIE, $token);
        $deleted = $this->deleteJson(self::BASE.'/auth/account', ['current_password' => 'local-test-secret-2026'])->assertOk();
        $cookie = $deleted->getCookie(Storage::COOKIE, false);
        $this->assertNotNull($cookie);
        $this->assertNull($cookie->getDomain());
        $this->assertTrue($cookie->isCleared());
        $this->getJson(self::BASE.'/auth/me')->assertUnauthorized();
    }

    private function register(string $email): string
    {
        $response = $this->postJson(self::BASE.'/auth/register', [
            'name' => 'Test Reader',
            'email' => $email,
            'country' => 'CO',
            'phone' => '+573005551010',
            'password' => 'local-test-secret-2026',
        ])->assertCreated()->assertCookie(Storage::COOKIE, null, false)->assertJsonMissingPath('data.phone');

        return $response->getCookie(Storage::COOKIE, false)->getValue();
    }
}

<?php

namespace Tests\Feature;

use App\Support\MySalmo\Storage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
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

# MySalmo API

## Account deletion

`DELETE /auth/account` requires the authenticated account's `current_password`. The account row and its dependent sessions, Psalm favorites, verse favorites and recovery tokens are deleted together in a transaction. Browser responses clear the host-only session cookie; mobile clients clear their secure local session only after success. The endpoint accepts no target account ID and cannot delete another account. The app offers deletion in Account, and the public web entry is `https://mysalmo.com/es/acerca#eliminar-cuenta` (English: `/en/about#eliminar-cuenta`).

MySalmo runs inside the existing Voitity Laravel process. Its routes are under `/api/v1/mysalmo`. Psalm text is a small read-only catalog with [attribution](../../src/resources/mysalmo/ATTRIBUTION.md). The PostgreSQL migration creates `mysalmo.accounts`, `mysalmo.sessions` `mysalmo.favorites`, `mysalmo.verse_favorites` and `mysalmo.password_resets` in the current database. It does not modify the Voitity user tables.

The API uses a host-only, HTTP-only session cookie with hash-only server storage and a fourteen-day expiration. The cookie is scoped to the MySalmo API; Bigmelo Sanctum credentials and MySalmo sessions are separate. JSON writes are restricted to the allowed web origins. Production serves the frontend and API on the same origin through CloudFront. Registration and sign-in set the session cookie for the host of that request, independent of the shared Laravel session domain.

## Develop against a local PostgreSQL database

The isolated compose configuration starts PostgreSQL and runs only the MySalmo migrations in the local database:

```sh
docker compose -f docker-compose.mysalmo.yml up --build -d
curl -fsS 'http://127.0.0.1:8014/api/v1/mysalmo/daily?lang=es'
```

Run the feature tests from `src/` with `composer install` and `php artisan test --filter=MySalmoApiTest`. The test runner uses an in-memory SQLite database. The production migration also supports a real PostgreSQL schema.

See [OpenAPI](openapi.yml) and the separate [Postman collection](../../postman/mysalmo-api.postman_collection.json). The `/favorites` list retains full Psalms. The `/favorites/verses` list returns saved verses across editions. Use `/favorites/verses/{language}/{psalm}/{verse}` to check, add or remove a verse. If an edition prints a range as one passage, requests for either number address the same favorite. Public lists and favorites use `page` and `per_page` with a default of 20 and a ceiling of 30. Search supports a Psalm number, a chapter:verse reference, and text in the selected edition.

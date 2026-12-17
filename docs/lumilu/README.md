# Lumilu mobile preview

Lumilu runs inside the existing BigMelo Laravel API at `https://api.bigmelo.com/api/v1/lumilu`. It uses the existing PostgreSQL connection, queue workers, Runway adapter, SES transport and S3 profiles bucket. No separate API, Cognito pool, DynamoDB table or database is required.

## Isolation

The additive migration `2026_12_17_010000_create_lumilu_schema.php` creates schema `lumilu` with `families`, `sessions`, `codes`, `avatars`, `rates`. All queries qualify these tables; the PostgreSQL search path and existing tables remain unchanged. SQLite tests use a `lumilu_` prefix. The migration does not create a database or change existing product accounts.

Authentication follows the isolated product-session pattern used by MySalmo: 256-bit opaque access, refresh and guest tokens; only SHA-256 hashes stored in Lumilu tables. BigMelo Sanctum tokens and MySalmo sessions cannot authenticate Lumilu routes. This deliberately avoids changing global Sanctum guards or token tables. Access tokens expire after 30 minutes; rotating refresh tokens and guest sessions last 30 days. Passwords and 6-digit email codes are hashed. Codes expire after 15 minutes, with account/IP limits and five validation attempts per 15-minute window. Password reset and logout revoke family sessions.

The mobile client stores secrets in Android Keystore or iOS Keychain. Credentials and photos are never included in application error responses.

## Private assets and generation

`filesystems.disks.lumilu` uses the existing profiles S3 bucket and **only `lumilu/photos/*` and `lumilu/avatars/*`**. The bucket policy's public prefixes do not include `lumilu/`. All uploads are private. Results and provider references use signed URLs valid for 15 minutes. Do not move these objects into the public `images/`, `videos/` or `audio/` directories.

`ProcessLumiluAvatar` uses the existing `VideoAIManager` Runway driver and configuration. It queues creation and polling, validates bounded downloads from provider domains, and deletes originals on completion/failure. A persisted start marker prevents retrying an ambiguous paid provider request. Parent-selected age, gender and proportions inform the prompt; name/nickname is not sent. No age/gender inference or real voice cloning.

`lumilu:prune` runs every ten minutes using the existing scheduler. It fails jobs older than 16 minutes (deleting originals), removes expired guest assets after 30 days, and removes expired sessions/codes/rates. Family results persist until deletion. Generation has per-owner 3/day, IP 5/day and global `LUMILU_DAILY_AVATAR_LIMIT` (default 20/day) quotas. This is a controlled preview, not paid subscription usage in the BigMelo product.

`SendLumiluCode` reuses the encrypted queue and SES. `lumilu.app` is a verified SES identity; sender `noreply@lumilu.app`. No provider secrets are copied into mobile code or this module. Defaults work on existing production configuration; optional `LUMILU_*` overrides live in `config/lumilu.php`.

## Deployment and rollback

Run focused tests and Pint, then deploy through the existing `prod` pipeline. Migrations run once before the API fleet restarts; the new schema is additive. Verify `/api/health`, MySalmo and `/api/v1/lumilu/health`, queue readiness, schema existence and private S3 access. Roll back the container image if needed; retain the new schema and user data. Never run a database reset or `migrate:fresh` in production.

Client contract: `postman/lumilu-api.postman_collection.json`. Native app and OpenSpec live in `Bigmelo-Labs/lumilu-app`. This preview has no playable stories, no billing endpoints and no active subscription checkout.

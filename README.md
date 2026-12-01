# Pixelforge image generator (PromptEdit take-home)

Laravel 13 + Vue 3 + Inertia app where signed-in users generate images through the
simulated Pixelforge API, pay Pixelforge's cost + 25%, and see live status and exact costs.

## Running locally

```powershell
composer install
npm install
copy .env.example .env   # then fill in the PIXELFORGE_* values
php artisan key:generate
php artisan migrate --seed   # admin@example.com / password, with $5 of credits
composer run dev             # server, queue worker, scheduler, logs, vite
```

Webhooks need a public URL: run a tunnel (`ngrok http 8000`, Cloudflare Tunnel or Expose)
and set `https://<tunnel>/webhooks/pixelforge` as the webhook URL of your **local** API key.
Put that key's `whsec_...` secret in `PIXELFORGE_WEBHOOK_SECRET`.

Make someone an admin (for the report): `php artisan app:make-admin you@example.com`.

Tests: `php artisan test` (no network needed; Pixelforge is faked).

## How it works

```
Generate page --estimate (debounced)--> GenerationController@estimate  (server-side price range)
              --submit--> store(): lock user, check balance, create row + credit hold
                          --> SubmitGeneration job --POST /v1/generations (Idempotency-Key)--> Pixelforge
Pixelforge --webhook--> PixelforgeWebhookController: verify HMAC, insert event (unique id), queue job
                          --> ProcessWebhookEvent --> GenerationUpdater::applyRemote()
Scheduler (every minute) --> generations:reconcile: poll stuck rows, resubmit unsent rows, retry downloads
```

Every update from Pixelforge (create response, webhook, or poll) goes through
`GenerationUpdater::applyRemote()`, so the state and money rules live in one place.

## Money

* **Unit:** integer nanodollars (1 USD = 1,000,000,000). No floats anywhere.
  A rate of `$12.50 / 1M tokens` is exactly `12,500` nanodollars per token
  (`Money::perTokenFromRatePerMillion`). Rates with more than 3 decimals are rejected, not rounded.
* **Provider cost** = Σ tokens × per-token rate, using the generation's **own** `rates`
  snapshot (fixed by Pixelforge at creation), never the current price list.
* **User charge** = provider cost × 125%, applied once to the total and rounded half up
  to a whole nanodollar. With the current rates every cost is a multiple of 4 nanodollars,
  so the markup is always exact (e.g. `0.305510000` → `0.381887500`).
* **Estimate** is a range: output and reference-image tokens are exact; text tokens are
  `ceil(chars/4) ±15%`; reasoning tokens use the quality's min..max. The UI shows the range,
  and we store and reserve the **maximum**, so the final charge is normally never above
  what the user saw.
* **Settle exactly once:** inside a DB transaction with the generation row locked; if
  `charged_nanousd` is already set we return. Failed generations settle at 0.
* **Balances (stretch):** an append-only `credit_transactions` ledger instead of a balance
  column. Submit writes a `hold` (−max estimate); completion writes one `settlement`
  (+ hold − actual charge, so a failure refunds everything). A unique
  `(generation_id, type)` index makes a second settlement impossible at the database level.
  Submission locks the user row so two quick submits can't spend the same balance.
* **Display:** amounts travel as exact decimal strings; the UI only trims trailing zeros.

## Robustness

| Situation | Handling |
|---|---|
| Duplicate webhook | `webhook_events.event_id` is unique; a second insert → 200, nothing else happens |
| Out-of-order webhook | Status only moves forward (queued → processing → final); final states are never overwritten |
| Webhook before the create response | We send `metadata.local_generation_id` and match on it |
| Lost webhook | `generations:reconcile` polls `GET /generations/{id}` for rows idle > 2 min |
| Bad/old signature | HMAC-SHA256 over `t.rawBody`, `hash_equals`, ±300 s → 400 |
| 503 overloaded / network error | Client retries 3× honoring `Retry-After` with exponential backoff + jitter, then the job backs off (up to 60 s) and keeps trying for 30 min |
| 429 rate / concurrency limit | Job is released for `Retry-After` seconds (no sleeping in workers). Before calling, it checks we don't already have 3 in flight |
| Retries creating duplicates | Every attempt sends the row's `Idempotency-Key` (a UUID stored on the row) |
| Content policy, validation, daily limit, bad key | Not retried; marked failed with a clear message; user not charged |
| Image URL expires after 24 h | PNG downloaded to our disk after success; served through an authorized route |

## Admin report (stretch)

`/admin/report`: per UTC day (by completion time, like Pixelforge bills) and per user:
credit spend, provider cost, profit, plus `GET /v1/usage` for the same range and a ✓/✗
showing whether our provider cost matches Pixelforge exactly.

## Known trade-offs

* If a submission gives up after 30 minutes of failures we mark it failed and refund.
  If Pixelforge had in fact accepted it (very unlikely, since every retry is an idempotent replay),
  a later webhook is logged as critical for an operator instead of silently re-charging the user.
* If real text tokens ever exceed the published +15% band, the user is charged the true
  cost (slightly above the shown maximum) rather than us under-recording it.
* Live status uses 3-second polling of the history page while something is running;
  broadcasting would also work but needs Reverb/Pusher.

## Deploying (Laravel Cloud)

1. Push to GitHub, create a Laravel Cloud app from the repo, and attach a database
   (Postgres or MySQL) and an object storage bucket.
2. Environment: `APP_ENV=production`, `APP_DEBUG=false`, `QUEUE_CONNECTION=database`,
   `PIXELFORGE_API_KEY` / `PIXELFORGE_WEBHOOK_SECRET` from a **separate** "production" key,
   and `PIXELFORGE_IMAGE_DISK=s3` (the bucket's disk).
3. Build: `composer install --no-dev && npm ci && npm run build`. Deploy: `php artisan migrate --force`.
4. Enable a **queue worker** and the **scheduler**.
5. In the Pixelforge dashboard set that key's webhook URL to `https://<app>/webhooks/pixelforge`
   and send a test ping.
6. Register, `php artisan app:make-admin <email>`, buy credits, make a few generations
   (try `[fail]`, `[duplicate]`, `[slow]`), and check that the admin report shows ✓ against `/v1/usage`.

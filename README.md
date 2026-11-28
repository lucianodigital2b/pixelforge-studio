# Pixelforge Studio

Image generation on top of the Pixelforge API, built with Laravel 13, Inertia and Vue 3 for the PromptEdit take-home.

Users sign in, write a prompt, see what it will cost before submitting, and follow each generation live until it finishes. Each user pays Pixelforge's cost plus 25%. Failed generations cost nothing.

## How the money works

- **Integers only.** Every amount is stored in **nanodollars**, as bigint `*_nano` columns, because Pixelforge's costs have 9 decimals. Floats are never used for money. `App\Support\Money` converts to and from Pixelforge's decimal strings with bcmath.
- **Provider cost.** It is computed from the final `usage`, priced at the `rates` on the generation object. Those are the rates Pixelforge fixed when it created the generation, so a price change in between can't make us bill differently.
  - Formula: `sum(tokens × rate per 1M) / 1,000,000`.
  - With today's rates the result is always an exact nanodollar. If a future rate ever produced a fraction, it rounds up. All of this lives in `App\Pricing\PriceCalculator`.
- **User price.** It is `ceil(provider cost × 1.25)` to the nanodollar, in integer math. The markup is set in `config/pixelforge.php`.
- **Estimate shown before submitting.** It is computed on the server from the live `GET /v1/pricing` (cached for 10 minutes), using the rules in the docs:
  - Text tokens are `ceil(chars / 4)`.
  - Output tokens are exact.
  - The UI shows a typical price (reasoning at the middle of the range), a minimum, and a maximum (text +15%, reasoning at its maximum).
- **Balances (stretch goal).** They work as a ledger (`credit_transactions`) plus a running `users.balance_nano`, and every change locks the user row.
  - On submit, the **maximum** price is held, so a user can never spend more than they have.
  - On success, the hold is released and the exact price is charged.
  - On failure, only the release happens, so the generation is free.
  - A unique index on `(generation_id, type)` guarantees a generation is never held, released or charged twice, even if code runs twice.
  - New users get $1.00 of welcome credit. The "Buy credits" page adds fake credits.

## Status changes, webhooks and failures

- **One place for status changes.** Everything goes through `App\Generations\GenerationStateMachine::apply()`: the create response, webhooks and polling.
  - It locks the generation row and only moves status forward (queued → processing → succeeded/failed).
  - A final status is never moved back or billed again. That covers duplicate events and late events, like a `generation.processing` that arrives after `succeeded`.
- **Webhooks.** The handler does four things:
  - Checks the HMAC signature against the raw body, with a 5-minute window to stop replays.
  - Saves the event with a unique `event_id`, using insert-or-ignore, so an event delivered twice, even at the same moment, is processed only once.
  - Queues the work.
  - Answers 204 right away.
- **Webhook before the create response.** Every request carries our own uuid in `metadata.generation_uuid`. A webhook that arrives before `POST /v1/generations` returns still finds its generation.
- **Submitting.** It happens in a queued job (`SubmitGeneration`), with our uuid as the `Idempotency-Key`. Because of that, retries can never create a second generation, even after a timeout.
  - **Retried:** 429 rate and concurrency limits, 503 overloaded, other 5xx and network errors. The job follows `Retry-After`, otherwise it backs off exponentially with jitter, and gives up after 15 minutes.
  - **Failed straight away (free):** `content_policy_violation`, `daily_limit_exceeded` and validation errors. The user sees the reason in their history.
- **Polling fallback.** Webhook delivery isn't guaranteed, so `pixelforge:reconcile` runs every minute and polls generations that have gone quiet for 2 minutes, at most 20 per run.
  - If we gave up on a submit but Pixelforge did accept it, its events still reach us. Pixelforge then wins, and the generation is billed correctly.
- **Images.** Pixelforge's signed `image_url` stops working 24 hours after completion, and a fresh one expires at the same moment. On `succeeded`, a queued job (`StoreGenerationImage`) copies the PNG to our public disk and the history shows that copy.
  - The download retries with backoff, and `pixelforge:reconcile` re-queues any copy that is still missing while the URL works. Billing never waits on it.

## Admin report (stretch goal)

`/admin/report` shows credit spend, provider cost and profit:
- **Per day and per user.** Days follow the UTC day the generation **completed**, because that's how Pixelforge bills.
- **Check against Pixelforge.** Each day is compared with `GET /v1/usage` for this key and marked as a match or a difference.

To make someone an admin: `php artisan app:make-admin email@example.com`.

## Running it

```bash
composer install && npm install && npm run build
cp .env.example .env && php artisan key:generate
php artisan migrate
php artisan queue:work      # submissions and webhook processing
php artisan schedule:work   # polling fallback
php artisan test
```

The `.env` file needs these values:
- `PIXELFORGE_API_KEY` and `PIXELFORGE_WEBHOOK_SECRET`, one key per environment.
- The webhook URL to set in the Pixelforge dashboard: `https://<host>/webhooks/pixelforge`.
- Optional: `PIXELFORGE_ADMIN_ON_REGISTER=true` makes every new account an admin. It is on in the deployed app during the review, so you can open the admin report with an account you register. Otherwise `php artisan app:make-admin <email>` grants it.

## Decisions I'd revisit with more time

- **Image storage.** Copies live on the server's disk. With more than one server they should go to object storage (S3 or R2).
- **Live status.** It works by polling with Inertia's `usePoll`, only while a generation is still running. Websockets would cut out the polling.
- **Charges above the hold.** If Pixelforge changed its rates between our estimate and the generation's creation, the final charge could go a little over the hold, and the balance can briefly go negative. That's better than charging the wrong amount.

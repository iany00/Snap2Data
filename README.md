# Snap2Data

[![CI](https://github.com/iany00/Snap2Data/actions/workflows/ci.yml/badge.svg)](https://github.com/iany00/Snap2Data/actions/workflows/ci.yml)
![PHPStan level max](https://img.shields.io/badge/PHPStan-level%20max-brightgreen)

**Reads receipts and handwritten timesheets with Claude and tells you which
fields to double-check: every value is checked against arithmetic, formats and
a second, independent reading, and the eval measures how many misreads that
catches and how many still slip through.**

Turning a photo into JSON with an LLM takes twenty lines. Snap2Data is about
the layer around that call, the part that decides whether you can use the
result: checks that do not rely on the model, a second independent reading when
the first one looks wrong, a UI that shows you which fields to look at, and an
eval harness that measures all of it.

## Eval results

Not run yet: the labelled photo set is being collected. `php artisan snap2data:eval` reads the labelled set in
[`eval/dataset`](eval/README.md) and writes [`docs/eval-results.md`](docs/eval-results.md):
for each configuration (Haiku alone, Sonnet alone, the cascade, at 1,600 and
2,576 px), fields / lines / documents correct, **misreads caught vs. missed**,
escalation rate, cost per document and p50 / p95 latency, as x / y over 3 runs.
How a field counts as correct: [`docs/eval-rules.md`](docs/eval-rules.md).

## Why model confidence isn't enough

What running vision extraction on real paperwork teaches:

1. **The model is wrong with confidence.** A 7 read as a 1 looks exactly as
   certain as a correct digit. Asking the model how sure it is gives you a
   second guess, not a check.
2. **Good signals are the ones you can verify.** Arithmetic (quantity × unit
   price = line total, lines add up to the total, VAT per rate adds up to the
   VAT total, end − start − break = hours), formats (real dates, not in the
   future; real times), plausibility (no 17-hour days). These are cheap, exact
   and independent of the model.
3. **Two independent readings that disagree cannot both be right.** When the
   checks fail, Sonnet reads the image again without seeing Haiku's answer.
   Every field they disagree on is marked, with both values, even if the
   arithmetic happens to work out.
4. **A strict schema pushes the model to invent.** If a field cannot be empty,
   the model fills it with something plausible. Every field here is nullable
   and the model lists what it could not read: grey, not a guess.
5. **Coherent misreads still get through.** A merchant name read wrong, or a
   misread that keeps the sums consistent, passes every check. The eval counts
   these as *missed* and the table shows them, rather than hiding them.

## How it works

```mermaid
flowchart LR
    U[Photo] --> I["Intake<br/>magic bytes · pixel limit from header<br/>resize to 1,600 px · re-encode JPEG (drops EXIF/GPS)"]
    I --> B{"Daily budget<br/>reserve worst case<br/>(atomic, Redis Lua)"}
    B -- over --> X[Refused: samples still work]
    B -- ok --> Q[(Redis queue<br/>3 workers)]
    Q --> H["Haiku 5.5<br/>structured output, all fields nullable"]
    H --> V1[Validator]
    V1 -- "≥1 invalid · ≥2 suspect ·<br/>required field unreadable · call failed" --> S["Sonnet 5.5<br/>same prompt, independent"]
    V1 -- clean --> R[Result]
    S --> V2[Validator + disagreement with Haiku]
    V2 --> R
    R --> UI["UI: ok / suspect / invalid / unreadable per field<br/>edit → POST /validate → same PHP rules"]
```

- **Validator** (`app/Extraction/Validation`): plain PHP, no model, no
  framework (an architecture test keeps all of `app/Extraction` free of
  Laravel; configuration is wired in `AppServiceProvider`). Money is compared in minor units as integers, never floats;
  receipts treat prices as VAT-inclusive by default so VAT is not counted twice;
  discounts are negative lines; weighed goods have fractional quantities. The UI
  re-runs the same rules through `POST /validate` after every edit: one
  implementation, not a TypeScript copy.
- **Claude call** (`app/Extraction/Claude`): official PHP SDK, structured
  outputs (`output_config.format`), `max_tokens` 4,096, effort `low`. A reply
  that stopped on `refusal` or `max_tokens` is never parsed; it counts as a
  failed reading and is a reason to escalate. API errors become failed
  readings, they do not crash the job. Only 429, 529 and other 5xx are
  retried, and only in the first 30 seconds; a timeout is never retried and
  is charged to the budget at the model's worst case, since it may have been
  billed.
- **Cascade** (`app/Extraction/Cascade`): fixed rules, no judgement calls. The
  same reading always gives the same decision.
- **Cost protection** (`app/Demo`): before a job is queued, the worst case for
  both models is reserved against a daily cap ($1 by default) in one atomic Lua
  script; when the job ends the reservation is replaced by the real cost. Rate
  limits per hashed IP (5/hour, 20/day), at most 3 documents read at once. Set
  a monthly limit in the Anthropic console as well: that is the last net (the
  budget counter lives in a Redis with no persistence, so a restart resets it).
- **Privacy**: the image and the result live only in Redis, expire after an
  hour, and the image is deleted as soon as the job is done. Telemetry
  (`extraction_runs`) stores cost, latency and verdict counts, never content.
  CSV export neutralizes cells that start with `=`, `+`, `-`, `@`.

### Testing something non-deterministic

- Unit and feature tests never call the API. The real client runs against
  recorded API responses (`tests/Fixtures/api`); the cascade and the queue run
  against a fake client with queued readings.
- The eval is the test for the model: a frozen labelled set, 3 runs per
  configuration, every count reported as x / y with its range. It runs by hand,
  not on every push, because it costs money.

## Run it locally

With Docker:

```bash
cp .env.example .env
docker compose run --rm --no-deps web php artisan key:generate --show   # paste into APP_KEY in .env
# set ANTHROPIC_API_KEY in .env
docker compose up -d --build
open http://localhost:8080
```

The containers always run in production mode. They publish port 8080 on
127.0.0.1 only and trust `X-Forwarded-*` headers, so put a reverse proxy with
TLS (Caddy, nginx) in front on the same host; without that trust, every
visitor would share the proxy's IP and one rate-limit bucket.

Without Docker (PHP 8.4 with `gd` and `redis`, Node 22, a local Redis):

```bash
composer install && npm ci && npm run build
cp .env.example .env && php artisan key:generate && php artisan migrate
ant auth login   # or set ANTHROPIC_API_KEY
php artisan serve & php artisan horizon
```

Checks:

```bash
composer test          # Pest: unit, feature and architecture tests, no API calls
composer analyse       # PHPStan, level max
composer format:check  # Pint
npm run typecheck      # vue-tsc
npm test               # Vitest: the result editor's logic
```

Eval and sample results (these call the API and print the worst-case cost first):

```bash
php artisan snap2data:eval --config=haiku,sonnet,cascade,cascade@2576 --runs=3
php artisan snap2data:samples
```

## Stack

Laravel 13, PHP 8.4, Vue 3 + TypeScript (Inertia), Tailwind, Redis + Horizon,
SQLite for telemetry, FrankenPHP in Docker. Claude Haiku 5.5 and Sonnet 5.5
through the official `anthropic-ai/sdk`.

## Licence

Code: MIT. Eval images and ground truth: CC0.

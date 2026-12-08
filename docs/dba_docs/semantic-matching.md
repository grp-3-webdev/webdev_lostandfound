# Semantic matching

This page explains how potential-match scoring works in BTA-SPOT: why a separate service exists, how a pair travels from PHP to the model and back, how the final number is calculated, and how to operate it.

The short version: PHP owns matching rules, thresholds, storage, and notifications. A required local Python service owns the sentence embeddings. If that service is unavailable, matching writes fail with HTTP 503 and roll back instead of substituting a different algorithm.

## Why a separate service

The E5 model has about 117 million parameters. It takes several seconds to load and roughly 1 GB of RAM while resident. PHP discards request state after every request, so loading the model inside `public/index.php` would reload it on each match and block the single-threaded `php -S` server. Keeping it in a long-running local process is the only practical option.

`SemanticMatchClient` posts to `SEMANTIC_SERVICE_URL`, which defaults to `http://127.0.0.1:8100`. The service is a required local dependency, like MariaDB, not a public API.

## Request flow

```text
Lost report created or updated
        |
        v
PotentialMatchService::findPotentialMatches()
        |
        v
for each eligible item:
    scorePair(report, item)
        |
        +--> SemanticMatchClient::score()
        |        |
        |        +--> POST http://127.0.0.1:8100/score
        |        |        |
        |        |        v
        |        |   semantic_service/main.py
        |        |   clean, embed, calibrate, blend
        |        |        |
        |        |        v
        |        |   {"score": 0-100, "components": {...}}
        |        |
        |        +--> throws SemanticMatchException on any failure
        |
        v
score >= 60 ? store potential_matches row and notify : skip
```

If the service is unhealthy or a score request fails, `SemanticMatchClient` throws, the surrounding transaction rolls back, and the endpoint returns HTTP 503. No score from a different algorithm is stored.

`findPotentialReports()` uses the same path in reverse when a found item is created. Updating matching fields on either side refreshes stored matches.

The PHP files involved:

1. `src/services/potentialMatchService.php` owns the loop, threshold, storage, and notifications.
2. `src/integrations/semanticMatchClient.php` owns the HTTP call and response validation.
3. `semantic_service/main.py` owns the model and scoring.

## The model

`intfloat/multilingual-e5-small` is used as provided, without retraining or a task head.

| Property | Value |
| --- | --- |
| Parameters | About 117M |
| Embedding size | 384 floats |
| Max tokens | 512 per text |
| Runtime | PyTorch, CPU only |
| License | MIT |
| Languages | Multilingual, including Tagalog |
| Disk | About 470 MB for the weights |
| RAM | About 1 GB with the PyTorch runtime |

E5 was trained with prefixes, so the service prepends them literally:

1. Lost report text is encoded as `query: <text>`.
2. Found item text is encoded as `passage: <text>`.

Skipping the prefixes measurably hurts E5 quality, so they are part of the contract, not decoration.

The weights download once into the Hugging Face cache, by default `~/.cache/huggingface/hub`. `SEMANTIC_MODEL_CACHE` can point somewhere else. After the first download the service works offline.

## Endpoints

### GET /health

```json
{
  "status": "ok",
  "model": "intfloat/multilingual-e5-small",
  "dimensions": 384
}
```

Use this for readiness checks. The PHP client does not call it; it calls `/score` directly.

### POST /score

Request:

```json
{
  "lost_report": {
    "title": "Black wallet",
    "description": "Black leather wallet with my student ID inside.",
    "category_id": 2,
    "location_id": 5,
    "date_lost": "2026-11-30"
  },
  "item": {
    "title": "Black leather wallet",
    "description": "Black bifold wallet with cards inside.",
    "category_id": 2,
    "location_id": 5,
    "date_found": "2026-12-01"
  }
}
```

Response:

```json
{
  "score": 90.11,
  "components": {
    "title": 90.0,
    "description": 75.78,
    "category": 100.0,
    "location": 100.0,
    "date": 96.67
  }
}
```

`score` is the only field PHP reads. `components` is diagnostic and shows each signal as 0 to 100 after normalization. PHP clamps the returned score to 0 through 100.

Validation rules:

1. The body must be a JSON object with `lost_report` and `item` objects.
2. `title` and `description` must be strings or null.
3. `category_id` and `location_id` must be integers, numeric strings, or null.
4. `date_lost` and `date_found` must be date strings or null.
5. The body must declare a `Content-Length` between 1 byte and 64 KB.

Errors return JSON with a `message` field:

| Status | Meaning |
| --- | --- |
| 400 | Missing or invalid body, types, numbers, or size |
| 404 | Unknown path |
| 500 | Scoring failed inside the model |

## How the score is calculated

### 1. Clean the text

Titles and descriptions are trimmed and converted to strings. Empty values are dropped. A field only participates when both sides have content.

### 2. Encode text per field

Title and description are encoded separately using the E5 prefixes:

1. `query: black wallet` against `passage: black leather wallet`
2. `query: black leather wallet with my student ID inside.` against `passage: black bifold wallet with cards inside.`

Each vector is normalized to unit length, so cosine similarity is a plain dot product.

### 3. Calibrate cosine similarity

Raw E5 cosine values are compressed: unrelated sentences often sit near 0.75, related ones near 0.9. Feeding the raw value into a 0 to 100 score would put almost everything above the 60-point threshold. Each field cosine is therefore mapped onto 0 to 1:

```text
similarity = clamp((cosine - 0.72) / (0.95 - 0.72), 0, 1)
```

The floor and ceiling are configurable through `SEMANTIC_COSINE_FLOOR` and `SEMANTIC_COSINE_CEILING`. The defaults were chosen from wallet, bottle, calculator, keys, umbrella, and Tagalog/English pairs in this project.

Example values from the current implementation:

| Pair | Cosine | Calibrated |
| --- | --- | --- |
| "black wallet" vs "black leather wallet" | 0.905 | 80.4 |
| "Casio calculator" vs "scientific calculator" | 0.895 | 75.9 |
| "nawala ang pitaka ko" vs "Nawala ang aking pitaka" | 0.919 | 86.5 |
| "black wallet" vs "Casio scientific calculator" | 0.756 | 15.6 |
| "blue water bottle" vs "set of three silver keys" | 0.722 | 0.8 |

### 4. Blend the signals

Category and location are exact comparisons. Date uses a proximity formula: closer dates score higher, and anything 30 or more days apart scores zero.

```text
date_similarity = max(0, 1 - abs(days_between) / 30)
```

| Signal | Weight | Comparison |
| --- | --- | --- |
| Title | 35% | Calibrated embedding cosine |
| Description | 25% | Calibrated embedding cosine |
| Category | 15% | Exact `category_id` equality |
| Location | 15% | Exact `location_id` equality |
| Date | 10% | `date_lost` against `date_found` |

Fields missing on either side are removed and the remaining weights are renormalized. A title-only pair is scored on title alone. A pair with no usable signals returns 0.

```text
score = round(clamp(sum(similarity * weight) / sum(weight) * 100, 0, 100), 2)
```

### 5. Apply the threshold in PHP

The service does not decide whether a match is real. `PotentialMatchService::scorePair()` returns the service score, and `findPotentialMatches()` stores a row only when the result is 60 or higher. Stored scores go into `potential_matches.semantic_score` as `NUMERIC(5,2)`.

## Failure behavior

`SemanticMatchClient` throws `SemanticMatchException` instead of returning a score when:

1. `SEMANTIC_SERVICE_URL` is empty or invalid.
2. `GET /health` does not return `{"status": "ok"}`.
3. The service refuses the connection within 1 second.
4. The request exceeds 5 seconds.
5. The response is not HTTP 2xx.
6. The response is not JSON or has no numeric `score`.

`PotentialMatchService` calls `assertAvailable()` once before a pass, so an unhealthy service fails fast. Callers catch the exception, roll back the surrounding transaction, and return HTTP 503. The lost report, item, or matching update is not saved, and no score is stored. There is no rule-based fallback.

## Embedding cache and concurrency

The service keeps an in-memory LRU-style cache of 1024 prefixed texts. When a lost report is compared against many items, the report title and description are encoded once and reused. Item texts are reused across later reports.

Encoding is guarded by a lock, so concurrent requests are serialized around the model. This is deliberate: it keeps CPU use predictable, and the service is called sequentially by the PHP matching loop anyway. The HTTP server is threaded so health checks and connections do not queue behind a model call.

The cache is per process and disappears on restart. It is not shared between workers and does not need persistence.

## Performance

Measured on the development machine with CPU-only PyTorch:

| Metric | Value |
| --- | --- |
| First load after download | About 311 seconds, download included |
| Load from warm cache | About 15 seconds |
| Resident memory | About 936 MB |
| Warm pair with cached texts | 2 to 3 ms |
| Cold pair with four new texts | About 70 ms |
| First pair after startup | About 180 ms |

Matching a report against 50 items encodes 2 report texts plus 2 item texts per item. With the cache and CPU inference, expect a few seconds for a full pass rather than milliseconds. That is acceptable for creation and update paths, which are not high-frequency endpoints.

## Configuration

The service reads these environment variables:

| Variable | Default | Purpose |
| --- | --- | --- |
| `SEMANTIC_HOST` | `127.0.0.1` | Bind address. Keep it on localhost. |
| `SEMANTIC_PORT` | `8100` | Bind port. |
| `SEMANTIC_MODEL` | `intfloat/multilingual-e5-small` | Model name or local path. |
| `SEMANTIC_MODEL_CACHE` | Hugging Face default | Optional weights directory. |
| `SEMANTIC_COSINE_FLOOR` | `0.72` | Cosine mapped to 0 similarity. |
| `SEMANTIC_COSINE_CEILING` | `0.95` | Cosine mapped to 1 similarity. |
| `SEMANTIC_LOG_SCORES` | `1` | Print one `[score]` line per request; set `0` to silence. |

The PHP side reads `SEMANTIC_SERVICE_URL` from `.env` and defaults to `http://127.0.0.1:8100`. It is not part of the editable settings set, so database settings do not override it.

Keep the service bound to `127.0.0.1`. It has no authentication, by design, because it is not meant to be reachable off the host.

## Running it

Install once:

```bash
uv venv --python 3.12 semantic_service/.venv
uv pip install --index-strategy unsafe-best-match --python semantic_service/.venv/bin/python -r semantic_service/requirements.txt
```

Start it next to the PHP server:

```bash
semantic_service/.venv/bin/python semantic_service/main.py
```

In deployment, run it under a process manager. A minimal systemd unit looks like this:

```ini
[Unit]
Description=BTA-SPOT semantic matching service
After=network.target

[Service]
WorkingDirectory=/path/to/sia_lostandfound
ExecStart=/path/to/sia_lostandfound/semantic_service/.venv/bin/python semantic_service/main.py
Restart=on-failure
RestartSec=5

[Install]
WantedBy=multi-user.target
```

The service logs request lines, a startup banner, and one `[score]` line per request by default (`SEMANTIC_LOG_SCORES=0` silences the score lines). It never logs titles, descriptions, or any other report or item content.

## Verifying it

Check the service directly:

```bash
curl -sS http://127.0.0.1:8100/health

curl -sS -X POST http://127.0.0.1:8100/score \
  -H 'Content-Type: application/json' \
  -d '{"lost_report":{"title":"Black wallet","description":"Black leather wallet with my student ID inside.","category_id":2,"location_id":5,"date_lost":"2026-11-30"},"item":{"title":"Black leather wallet","description":"Black bifold wallet with cards inside.","category_id":2,"location_id":5,"date_found":"2026-12-01"}}'
```

The current implementation returns 90.11 for that pair.

Check the PHP client with the service running:

```php
$client = new SemanticMatchClient(Connection::getAdminConnection());
var_dump($client->isHealthy());
var_dump($client->score($lostReport, $item));
```

Stop the service and call `score()` again. It throws `SemanticMatchException`, and any endpoint that triggers matching returns HTTP 503.

## Known limits

1. Short cross-language titles are the weak spot. "Nawala ang pitaka ko" against "black leather wallet" is 0.810 raw cosine, close to unrelated English pairs. Descriptions and category/location signals carry those cases.
2. Only one model and one text representation are used. There is no reranker, no query expansion, and no learned threshold.
3. The service scores one pair per HTTP request. The PHP loop can be batched later if match volume grows.
4. Category and location are hard equality checks, not learned similarity. A misplaced "Gym" versus "Gymnasium" location will not match until the data uses one value.
5. The model runs on CPU. Response time scales with the number of unique texts, not with the number of pairs once the cache is warm.
6. The embedding space is fixed. Changing models or recalibrating floor and ceiling changes stored scores only for new matches; existing rows keep whatever they were written with.

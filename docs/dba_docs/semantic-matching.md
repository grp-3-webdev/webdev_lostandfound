# Semantic matching

This page explains how potential-match scoring works in BTA-SPOT: which model produces the embeddings, how a pair travels from PHP to Cloudflare and back, how the final number is calculated, and how to operate it.

The short version: PHP owns matching rules, thresholds, storage, and notifications. Cloudflare Workers AI owns the sentence embeddings. If the model cannot be reached, matching writes fail with HTTP 503 and roll back instead of substituting a different algorithm.

## Why Cloudflare Workers AI

Embedding models need a Python runtime, PyTorch, and roughly 1 GB of RAM while resident. The deployment target for this project is shared PHP hosting, which provides none of those things.

Cloudflare Workers AI runs `@cf/baai/bge-m3` on Cloudflare's hardware and exposes it over a plain HTTPS endpoint. The PHP process only needs `curl`, so matching works on shared hosting with no extra server, no model download, and no long-running background process.

`CloudflareEmbeddingClient` posts to:

```text
POST https://api.cloudflare.com/client/v4/accounts/{account_id}/ai/run/@cf/baai/bge-m3
```

with a JSON body of the form `{"text": ["...", "..."]}`. The response contains one 1024-dimension vector per input string.

## Request flow

```text
Lost report created or updated
        |
        v
PotentialMatchService::findPotentialMatches()
        |
        v
collect report title/description + every candidate title/description
        |
        v
CloudflareEmbeddingClient::embed()
        |
        +--> one batched POST per 50 texts
        |        |
        |        +--> Cloudflare Workers AI
        |                 returns text -> 1024-dim vector
        |
        +--> throws SemanticMatchException on any failure
        |
        v
MatchScorer::score(report, item, vectors) for each candidate
        |
        v
score >= 60 ? store potential_matches row and notify : skip
```

Scoring happens after the embedding call returns, so a failed model request prevents every write in that pass. There are no partial results.

## Scoring

Title and description are compared with cosine similarity of the embeddings. Category, location, and date are compared directly.

| Field | Weight | Comparison |
| --- | --- | --- |
| Title | 0.35 | Calibrated cosine similarity |
| Description | 0.25 | Calibrated cosine similarity |
| Category | 0.15 | Same `category_id` scores 1, otherwise 0 |
| Location | 0.15 | Same `location_id` scores 1, otherwise 0 |
| Date | 0.10 | `1 - days_apart / 30`, clamped to 0 |

Weights are renormalized over the fields both records provide, so a missing description or null date does not drag the score down.

Cosine is calibrated before weighting:

```text
similarity = clamp((cosine - floor) / (ceiling - floor), 0, 1)
```

with `floor = 0.45` and `ceiling = 0.85` by default. These come from the bge-m3 distribution: unrelated short texts sit near 0.45, near-duplicates sit above 0.85.

Final score:

```text
score = round(clamp(sum(similarity * weight) / sum(weight) * 100, 0, 100), 2)
```

### Apply the threshold in PHP

The model does not decide whether a match is real. `PotentialMatchService` stores a row only when the score is 60 or higher. Stored scores go into `potential_matches.semantic_score` as `NUMERIC(5,2)`.

## Failure behavior

`CloudflareEmbeddingClient` throws `SemanticMatchException` instead of returning vectors when:

1. `CF_ACCOUNT_ID` or `CF_API_TOKEN` is empty.
2. The connection cannot be opened within 3 seconds.
3. The request exceeds 7 seconds.
4. Cloudflare returns a non-2xx response or `success: false`.
5. The response does not contain one vector per input text.
6. A returned vector is empty.

`PotentialMatchService` calls `assertAvailable()` once before a pass, so missing credentials fail fast without hitting the network. Callers catch the exception and return HTTP 503. The lost report, item, or matching update is not saved, and no score is stored. There is no lexical or rule-based fallback, by design.

## Batching and limits

One matching pass needs the subject text plus two texts per candidate. Fifty candidates is about 101 texts, so the client splits work into requests of at most 50 texts and merges the vectors.

The Cloudflare free plan allows 10,000 Neurons per day, reset at 00:00 UTC, and about 50 requests per minute. Embeddings cost roughly 1,075 Neurons per million input tokens, so a matching pass of a few hundred tokens is a negligible fraction of the daily quota. A full demo will not approach the limit.

The PHP request must finish inside the host's execution limit, so the client uses a 3 second connect timeout and a 7 second total timeout. That keeps a matching pass inside a 10 second PHP limit even when the model is slow.

## Configuration

The PHP side reads these values from `.env`:

| Variable | Default | Purpose |
| --- | --- | --- |
| `CF_ACCOUNT_ID` | none | Cloudflare account ID that owns the Workers AI allowance |
| `CF_API_TOKEN` | none | API token with the `Workers AI: Read` permission |
| `CF_EMBEDDING_MODEL` | `@cf/baai/bge-m3` | Model name; quote the value because it starts with `@` |
| `SEMANTIC_COSINE_FLOOR` | `0.45` | Cosine mapped to 0 similarity |
| `SEMANTIC_COSINE_CEILING` | `0.85` | Cosine mapped to 1 similarity |

The values are read through `IntegrationConfig`, so a database setting with the same key takes precedence if one is added later. They are not part of the editable settings page.

Create the token under **My Profile → API Tokens → Create Custom Token**, with **Account → Workers AI → Read**. No card is required. Treat the token like a password: it belongs in `.env`, never in git.

## Health check

`GET /api/admin/system-health` reports the semantic block. It performs a single one-text embedding request, so `running` means the token, account, model, and quota all work:

```json
{
  "name": "Semantic matching",
  "status": "running",
  "model": "@cf/baai/bge-m3",
  "dimensions": 1024,
  "summary": "Cloudflare Workers AI embeddings are online."
}
```

`unavailable` means either the credentials are missing or the probe failed. Check the PHP error log for the `[semantic]` line, which includes the HTTP status and Cloudflare's error message.

## Legacy implementation

`semantic_service/` contains the earlier local Python implementation using `intfloat/multilingual-e5-small`. The application no longer calls it. It is kept for reference and for local experimentation; `SemanticMatchClient` remains in the tree but is not wired into matching.

There is no `SEMANTIC_PROVIDER` setting or equivalent switch, so Cloudflare Workers AI is the only runtime path. Setting `SEMANTIC_SERVICE_URL` has no effect on matching; the app ignores it. Running `semantic_service/main.py` alongside the app does not change how scores are produced.

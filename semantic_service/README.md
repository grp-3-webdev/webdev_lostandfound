# Semantic matching service (legacy)

> **Not used by BTA-SPOT.** The application now gets embeddings from Cloudflare Workers AI (`@cf/baai/bge-m3`) through `CloudflareEmbeddingClient` and scores pairs in PHP with `MatchScorer`. Nothing in the app calls this service, and there is no configuration switch to select it. This folder is kept for reference and offline experimentation only.

Local HTTP service that scores a lost report against a found item using
[`intfloat/multilingual-e5-small`](https://huggingface.co/intfloat/multilingual-e5-small).
The legacy PHP client is `src/integrations/semanticMatchClient.php`; it is not
loaded into the matching flow.

For the current design, scoring math, failure behavior, and known limits, see
[docs/dba_docs/semantic-matching.md](../docs/dba_docs/semantic-matching.md).

The model is multilingual, covers Tagalog, and runs on CPU. It is downloaded
once into the Hugging Face cache, then the service works offline.

## Setup

Create the virtual environment and install the CPU-only dependencies:

```bash
uv venv --python 3.12 semantic_service/.venv
uv pip install --index-strategy unsafe-best-match --python semantic_service/.venv/bin/python -r semantic_service/requirements.txt
```

Pre-download the model (optional, the service also does this on first start):

```bash
semantic_service/.venv/bin/python -c "from sentence_transformers import SentenceTransformer; SentenceTransformer('intfloat/multilingual-e5-small')"
```

## Run

```bash
semantic_service/.venv/bin/python semantic_service/main.py
```

By default it binds `127.0.0.1:8100`, loads the model once, and stays running.
Expect about 1 GB of RAM for the loaded model and PyTorch runtime.
This address is where the legacy PHP client would look if it were wired in
again; the current app ignores it.

```ini
SEMANTIC_SERVICE_URL=http://127.0.0.1:8100
```

The app does not require this service. Matching uses Cloudflare Workers AI;
if the model call fails, the write returns HTTP 503 instead of using a
rule-based score.

## Endpoints

`GET /health`

```json
{ "status": "ok", "model": "intfloat/multilingual-e5-small", "dimensions": 384 }
```

`POST /score`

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
  "score": 91.4,
  "components": {
    "title": 88.0,
    "description": 84.2,
    "category": 100.0,
    "location": 100.0,
    "date": 96.7
  }
}
```

`score` is the final 0-100 value this legacy service returns. The current
application does not consume it. `components` is diagnostic only.

## Scoring

Text similarity uses E5 embeddings with the required prefixes: `query:` for the
lost report and `passage:` for the found item. Title and description are encoded
separately. Cosine similarity is mapped onto 0-1 with a floor of 0.72 and a
ceiling of 0.95, because raw E5 cosine values for unrelated sentences are still
fairly high.

Signals are combined with fixed weights: title 35%, description 25%, category
15%, location 15%, date 10%. Fields missing on either side are dropped and the
remaining weights are normalized.

| Variable | Default | Purpose |
| --- | --- | --- |
| `SEMANTIC_HOST` | `127.0.0.1` | Bind address. Keep it on localhost. |
| `SEMANTIC_PORT` | `8100` | Bind port. |
| `SEMANTIC_MODEL` | `intfloat/multilingual-e5-small` | Model name or local path. |
| `SEMANTIC_MODEL_CACHE` | Hugging Face default | Optional cache directory. |
| `SEMANTIC_COSINE_FLOOR` | `0.72` | Cosine mapped to 0 similarity. |
| `SEMANTIC_COSINE_CEILING` | `0.95` | Cosine mapped to 1 similarity. |
| `SEMANTIC_LOG_SCORES` | `1` | Print one `[score]` line per request; set `0` to silence. |

Invalid bodies return 400. The service logs request lines, the startup banner,
and one `[score]` line per request by default. It never logs report or item text.

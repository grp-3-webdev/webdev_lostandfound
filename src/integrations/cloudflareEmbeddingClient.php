<?php

/**
 * Embedding client for Cloudflare Workers AI.
 *
 * Sends text to the bge-m3 embedding model over the Cloudflare REST API and
 * returns one 1024-dimension vector per input string. Matching depends on the
 * model, so every failure throws SemanticMatchException and the request
 * surfaces as HTTP 503 instead of silently degrading.
 */
class CloudflareEmbeddingClient {
    private const API_BASE = 'https://api.cloudflare.com/client/v4/accounts';
    private const DEFAULT_MODEL = '@cf/baai/bge-m3';
    private const BATCH_SIZE = 50;
    private const CONNECT_TIMEOUT = 3;
    private const TOTAL_TIMEOUT = 7;

    private ?PDO $connection;
    private ?string $accountId = null;
    private ?string $apiToken = null;
    private string $model = self::DEFAULT_MODEL;
    private float $cosineFloor = 0.45;
    private float $cosineCeiling = 0.85;
    private bool $initialized = false;

    public function __construct(?PDO $connection = null) {
        $this->connection = $connection;
    }

    private function initialize(): void {
        if ($this->initialized) {
            return;
        }

        $this->initialized = true;
        $config = new IntegrationConfig($this->connection);

        $this->accountId = $this->cleanValue($config->get('cf_account_id', 'CF_ACCOUNT_ID'));
        $this->apiToken = $this->cleanValue($config->get('cf_api_token', 'CF_API_TOKEN'));

        $model = $this->cleanValue($config->get('cf_embedding_model', 'CF_EMBEDDING_MODEL'));
        if ($model !== null) {
            $this->model = $model;
        }

        $floor = $config->get('semantic_cosine_floor', 'SEMANTIC_COSINE_FLOOR');
        if (is_numeric($floor)) {
            $this->cosineFloor = (float) $floor;
        }

        $ceiling = $config->get('semantic_cosine_ceiling', 'SEMANTIC_COSINE_CEILING');
        if (is_numeric($ceiling)) {
            $this->cosineCeiling = (float) $ceiling;
        }
    }

    private function cleanValue(?string $value): ?string {
        if ($value === null) {
            return null;
        }

        $value = trim($value);
        return $value === '' ? null : $value;
    }

    public function isEnabled(): bool {
        $this->initialize();
        return $this->accountId !== null && $this->apiToken !== null;
    }

    public function assertAvailable(): void {
        if (!$this->isEnabled()) {
            throw new SemanticMatchException(
                'Cloudflare Workers AI credentials are not configured. Set CF_ACCOUNT_ID and CF_API_TOKEN.'
            );
        }
    }

    public function model(): string {
        $this->initialize();
        return $this->model;
    }

    public function cosineFloor(): float {
        $this->initialize();
        return $this->cosineFloor;
    }

    public function cosineCeiling(): float {
        $this->initialize();
        return $this->cosineCeiling;
    }

    /**
     * Return a health shape matching the previous semantic service payload.
     * A single embedding request proves the token, account, and quota work.
     */
    public function getHealth(): ?array {
        if (!$this->isEnabled()) {
            return null;
        }

        try {
            $vectors = $this->embed(['semantic health probe']);
        } catch (SemanticMatchException $exception) {
            error_log('[semantic] health check failed: ' . $exception->getMessage());
            return null;
        }

        $first = reset($vectors);

        return [
            'status' => 'ok',
            'model' => $this->model,
            'dimensions' => is_array($first) ? count($first) : 0
        ];
    }

    /**
     * Embed a list of strings in as few requests as possible.
     *
     * @param string[] $texts
     * @return array<string, float[]> Map of input text to its embedding vector.
     *
     * @throws SemanticMatchException when the model cannot return vectors.
     */
    public function embed(array $texts): array {
        $this->assertAvailable();

        $unique = [];
        foreach ($texts as $text) {
            $text = trim((string) $text);
            if ($text !== '' && !isset($unique[$text])) {
                $unique[$text] = true;
            }
        }

        if ($unique === []) {
            return [];
        }

        $vectors = [];
        foreach (array_chunk(array_keys($unique), self::BATCH_SIZE) as $batch) {
            foreach ($this->requestEmbeddings($batch) as $text => $vector) {
                $vectors[$text] = $vector;
            }
        }

        return $vectors;
    }

    /**
     * @param string[] $texts
     * @return array<string, float[]>
     */
    private function requestEmbeddings(array $texts): array {
        $url = sprintf(
            '%s/%s/ai/run/%s',
            self::API_BASE,
            rawurlencode((string) $this->accountId),
            $this->model
        );

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $this->apiToken,
                'Content-Type: application/json'
            ],
            CURLOPT_POSTFIELDS => json_encode(['text' => array_values($texts)]),
            CURLOPT_CONNECTTIMEOUT => self::CONNECT_TIMEOUT,
            CURLOPT_TIMEOUT => self::TOTAL_TIMEOUT
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);

        if ($response === false) {
            $message = sprintf('Cloudflare embedding request failed: %s', $error !== '' ? $error : 'unknown curl error');
            error_log('[semantic] ' . $message);
            throw new SemanticMatchException($message);
        }

        $data = json_decode($response, true);

        if ($httpCode < 200 || $httpCode >= 300 || !is_array($data) || ($data['success'] ?? false) !== true) {
            $message = sprintf(
                'Cloudflare embedding request rejected: http=%d %s',
                $httpCode,
                $this->extractError($data)
            );
            error_log('[semantic] ' . $message);
            throw new SemanticMatchException($message);
        }

        $rows = $data['result']['data'] ?? null;

        if (!is_array($rows) || count($rows) !== count($texts)) {
            $message = 'Cloudflare embedding response returned an unexpected number of vectors.';
            error_log('[semantic] ' . $message);
            throw new SemanticMatchException($message);
        }

        $vectors = [];
        foreach (array_values($texts) as $index => $text) {
            $vector = $rows[$index] ?? null;

            if (!is_array($vector) || $vector === []) {
                $message = 'Cloudflare embedding response contained an empty vector.';
                error_log('[semantic] ' . $message);
                throw new SemanticMatchException($message);
            }

            $vectors[$text] = array_map('floatval', $vector);
        }

        return $vectors;
    }

    private function extractError($data): string {
        if (!is_array($data)) {
            return 'unreadable response';
        }

        $first = $data['errors'][0] ?? null;
        if (is_array($first) && isset($first['message'])) {
            return (string) $first['message'];
        }

        return 'no error details returned';
    }
}

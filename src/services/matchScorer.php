<?php

/**
 * Weighted similarity scoring for a lost report and a found item.
 *
 * Mirrors the scoring used by the Cloudflare Worker build: title and
 * description are compared with cosine similarity of bge-m3 embeddings, while
 * category, location, and date are compared directly.
 */
class MatchScorer {
    private const DATE_WINDOW_DAYS = 30;

    private const WEIGHTS = [
        'title' => 0.35,
        'description' => 0.25,
        'category' => 0.15,
        'location' => 0.15,
        'date' => 0.10
    ];

    /**
     * @param array $lostReport Lost report row with title, description, category_id, location_id, date_lost.
     * @param array $item Found item row with title, description, category_id, location_id, date_found.
     * @param array<string, float[]> $vectors Map of text to embedding vector.
     */
    public static function score(
        array $lostReport,
        array $item,
        array $vectors,
        float $cosineFloor = 0.45,
        float $cosineCeiling = 0.85
    ): float {
        $weightedTotal = 0.0;
        $totalWeight = 0.0;

        foreach (['title', 'description'] as $field) {
            $left = trim((string) ($lostReport[$field] ?? ''));
            $right = trim((string) ($item[$field] ?? ''));

            if ($left === '' || $right === '') {
                continue;
            }

            if (!isset($vectors[$left]) || !isset($vectors[$right])) {
                continue;
            }

            $similarity = self::calibrate(
                self::cosine($vectors[$left], $vectors[$right]),
                $cosineFloor,
                $cosineCeiling
            );

            $weightedTotal += $similarity * self::WEIGHTS[$field];
            $totalWeight += self::WEIGHTS[$field];
        }

        $categorySimilarity = self::idSimilarity($lostReport['category_id'] ?? null, $item['category_id'] ?? null);
        if ($categorySimilarity !== null) {
            $weightedTotal += $categorySimilarity * self::WEIGHTS['category'];
            $totalWeight += self::WEIGHTS['category'];
        }

        $locationSimilarity = self::idSimilarity($lostReport['location_id'] ?? null, $item['location_id'] ?? null);
        if ($locationSimilarity !== null) {
            $weightedTotal += $locationSimilarity * self::WEIGHTS['location'];
            $totalWeight += self::WEIGHTS['location'];
        }

        $dateSimilarity = self::dateSimilarity($lostReport['date_lost'] ?? null, $item['date_found'] ?? null);
        if ($dateSimilarity !== null) {
            $weightedTotal += $dateSimilarity * self::WEIGHTS['date'];
            $totalWeight += self::WEIGHTS['date'];
        }

        if ($totalWeight <= 0.0) {
            return 0.0;
        }

        return round(self::clamp(($weightedTotal / $totalWeight) * 100, 0.0, 100.0), 2);
    }

    private static function clamp(float $value, float $low, float $high): float {
        return max($low, min($high, $value));
    }

    private static function calibrate(float $cosine, float $floor, float $ceiling): float {
        if ($ceiling <= $floor) {
            return self::clamp($cosine, 0.0, 1.0);
        }

        return self::clamp(($cosine - $floor) / ($ceiling - $floor), 0.0, 1.0);
    }

    /**
     * @param float[] $a
     * @param float[] $b
     */
    private static function cosine(array $a, array $b): float {
        $length = min(count($a), count($b));
        $dot = 0.0;
        $normA = 0.0;
        $normB = 0.0;

        for ($i = 0; $i < $length; $i++) {
            $dot += $a[$i] * $b[$i];
            $normA += $a[$i] * $a[$i];
            $normB += $b[$i] * $b[$i];
        }

        if ($normA <= 0.0 || $normB <= 0.0) {
            return 0.0;
        }

        return $dot / (sqrt($normA) * sqrt($normB));
    }

    private static function idSimilarity($left, $right): ?float {
        if ($left === null || $right === null) {
            return null;
        }

        return (int) $left === (int) $right ? 1.0 : 0.0;
    }

    private static function dateSimilarity($dateLost, $dateFound): ?float {
        if ($dateLost === null || $dateFound === null) {
            return null;
        }

        $first = self::parseDate((string) $dateLost);
        $second = self::parseDate((string) $dateFound);

        if ($first === null || $second === null) {
            return null;
        }

        $days = abs($first->getTimestamp() - $second->getTimestamp()) / 86400;
        return max(0.0, 1.0 - ($days / self::DATE_WINDOW_DAYS));
    }

    private static function parseDate(string $value): ?DateTimeImmutable {
        $value = substr($value, 0, 10);
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        if (!$date instanceof DateTimeImmutable) {
            return null;
        }

        return $date;
    }
}

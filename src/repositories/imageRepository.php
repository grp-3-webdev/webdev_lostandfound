<?php

class ImageRepository {
    private PDO $connection;

    private array $imageTables = [
        'items' => [
            'table' => 'item_images',
            'id' => 'item_image_id',
            'foreign_key' => 'item_id'
        ],
        'lost-reports' => [
            'table' => 'lost_report_images',
            'id' => 'lost_report_image_id',
            'foreign_key' => 'report_id'
        ],
        'claims' => [
            'table' => 'claim_images',
            'id' => 'claim_image_id',
            'foreign_key' => 'claim_id'
        ],
        'student-id' => [
            'table' => 'student_id_images',
            'id' => 'student_id_image_id',
            'foreign_key' => 'user_id',
            'conflict_column' => 'user_id'
        ],
        'claim-evidence' => [
            'table' => 'claim_evidence_images',
            'id' => 'ev_image_id',
            'foreign_key' => 'evidence_id'
        ]
    ];

    public function __construct(PDO $connection) {
        $this->connection = $connection;
    }

    public function create(string $entityType, int $entityId, string $storageKey, string $mimeType): bool {
        $imageTable = $this->imageTables[$entityType];
        $params = [
            'entityId' => $entityId,
            'storageKey' => $storageKey,
            'mimeType' => $mimeType
        ];

        if (isset($imageTable['conflict_column'])) {
            // MariaDB requires UPDATE privilege on every column in the INSERT
            // list of an INSERT ... ON DUPLICATE KEY UPDATE, including the
            // unique key. The public role only has column-level UPDATE on
            // storage_key, mime_type, and created_at, so update first and
            // insert only when no row exists.
            $stmt = $this->connection->prepare(
                "UPDATE {$imageTable['table']}
                SET storage_key = :storageKey,
                    mime_type = :mimeType,
                    created_at = CURRENT_TIMESTAMP
                WHERE {$imageTable['foreign_key']} = :entityId"
            );
            $stmt->execute($params);

            if ($stmt->rowCount() > 0) {
                return true;
            }

            $stmt = $this->connection->prepare(
                "SELECT 1 FROM {$imageTable['table']}
                WHERE {$imageTable['foreign_key']} = :entityId
                LIMIT 1"
            );
            $stmt->execute(['entityId' => $entityId]);

            if ($stmt->fetchColumn()) {
                return true;
            }
        }

        $sql = "INSERT INTO {$imageTable['table']} ({$imageTable['foreign_key']}, storage_key, mime_type)
            VALUES (:entityId, :storageKey, :mimeType)";

        $stmt = $this->connection->prepare($sql);

        return $stmt->execute($params);
    }

    public function getForEntity(string $entityType, int $entityId): array {
        $imageTable = $this->imageTables[$entityType];
        $stmt = $this->connection->prepare(
            "SELECT {$imageTable['id']} AS image_id, storage_key, mime_type, created_at
            FROM {$imageTable['table']}
            WHERE {$imageTable['foreign_key']} = :entityId
            ORDER BY created_at, {$imageTable['id']}"
        );
        $stmt->execute(['entityId' => $entityId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function deleteForEntity(string $entityType, int $entityId, int $imageId): array|false {
        $imageTable = $this->imageTables[$entityType];
        // First get the storage_key before deleting
        $stmt = $this->connection->prepare(
            "SELECT storage_key FROM {$imageTable['table']}
            WHERE {$imageTable['id']} = :imageId AND {$imageTable['foreign_key']} = :entityId"
        );
        $stmt->execute(['imageId' => $imageId, 'entityId' => $entityId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return false;
        }

        $stmt = $this->connection->prepare(
            "DELETE FROM {$imageTable['table']}
            WHERE {$imageTable['id']} = :imageId AND {$imageTable['foreign_key']} = :entityId"
        );
        $stmt->execute(['imageId' => $imageId, 'entityId' => $entityId]);

        return $row;
    }

    public function deleteStudentIdImage(int $userId): array|false {
        // First get the storage_key before deleting
        $stmt = $this->connection->prepare(
            'SELECT storage_key FROM student_id_images WHERE user_id = :userId'
        );
        $stmt->execute(['userId' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return false;
        }

        $stmt = $this->connection->prepare(
            'DELETE FROM student_id_images WHERE user_id = :userId'
        );
        $stmt->execute(['userId' => $userId]);

        return $row;
    }

    public function getById(string $entityType, int $imageId): array|false {
        $imageTable = $this->imageTables[$entityType];
        $stmt = $this->connection->prepare(
            "SELECT {$imageTable['id']} AS image_id, storage_key, mime_type
            FROM {$imageTable['table']}
            WHERE {$imageTable['id']} = :imageId"
        );
        $stmt->execute(['imageId' => $imageId]);

        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
}

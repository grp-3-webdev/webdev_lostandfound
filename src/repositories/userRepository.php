<?php

class UserRepository {
    private PDO $connection;

    public function __construct(PDO $connection) {
        $this->connection = $connection;
    }

    public function getConnection(): PDO {
        return $this->connection;
    }

    public function getAll(): array {
        $stmt = $this->connection->prepare(
            'SELECT user_id, full_name, student_number, email, phone_number,
                default_contact_pref, registration_status, reviewed_by, reviewed_at,
                created_at
            FROM users
            ORDER BY created_at DESC, user_id DESC'
        );
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getPending(): array {
        $stmt = $this->connection->prepare(
            'SELECT user_id, full_name, student_number, email, phone_number,
                default_contact_pref, registration_status, reviewed_by, reviewed_at,
                created_at
            FROM users
            WHERE registration_status = \'pending\'
            ORDER BY created_at, user_id'
        );
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getById(int $id): array|false {
        $stmt = $this->connection->prepare(
            'SELECT user_id, full_name, student_number, email, phone_number,
                default_contact_pref, registration_status, reviewed_by, reviewed_at,
                created_at
            FROM users
            WHERE user_id = :id'
        );
        $stmt->execute(['id' => $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function getByStudentNumber(string $studentNumber): array|false {
        $stmt = $this->connection->prepare(
            'SELECT * FROM users WHERE student_number = :studentNumber'
        );
        $stmt->execute(['studentNumber' => $studentNumber]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function getByEmail(string $email): array|false {
        $stmt = $this->connection->prepare(
            'SELECT * FROM users WHERE LOWER(email) = LOWER(:email)
            ORDER BY user_id
            LIMIT 1'
        );
        $stmt->execute(['email' => $email]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function emailExists(string $email, ?int $exceptUserId = null): bool {
        $sql = 'SELECT 1 FROM users WHERE LOWER(email) = LOWER(:email)';
        $params = ['email' => $email];

        if ($exceptUserId !== null) {
            $sql .= ' AND user_id <> :exceptUserId';
            $params['exceptUserId'] = $exceptUserId;
        }

        $stmt = $this->connection->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn() !== false;
    }

    public function studentNumberExists(string $studentNumber): bool {
        $stmt = $this->connection->prepare(
            'SELECT 1 FROM users WHERE student_number = :studentNumber'
        );
        $stmt->execute(['studentNumber' => $studentNumber]);
        return $stmt->fetchColumn() !== false;
    }

    public function create(User $user): array|false {
        $stmt = $this->connection->prepare(
            'INSERT INTO users (
                full_name, student_number, email, phone_number,
                default_contact_pref, password, registration_status
            ) VALUES (
                :fullName, :studentNumber, :email, :phoneNumber,
                :defaultContactPref, :password, \'pending\'
            )'
        );

        $stmt->execute([
            'fullName' => $user->getFullName(),
            'studentNumber' => $user->getStudentNumber(),
            'email' => $user->getEmail(),
            'phoneNumber' => $user->getPhoneNumber(),
            'defaultContactPref' => $user->getDefaultContactPreference(),
            'password' => $user->getPassword()
        ]);

        if (!$stmt->rowCount()) {
            return false;
        }

        $userId = (int) $this->connection->lastInsertId();
        return $this->getById($userId);
    }

    public function update(int $userId, array $data): bool {
        $allowedFields = ['full_name', 'student_number', 'email', 'phone_number', 'default_contact_pref', 'password'];
        $updates = [];

        foreach ($data as $field => $value) {
            if (!in_array($field, $allowedFields, true)) {
                continue;
            }

            $updates[] = "$field = :$field";
        }

        if (empty($updates)) return false;

        $sql = 'UPDATE users SET ' . implode(', ', $updates) . ' WHERE user_id = :userId';
        $stmt = $this->connection->prepare($sql);

        return $stmt->execute([...$data, 'userId' => $userId]);
    }

    public function resubmit(int $userId, User $user): bool {
        // The public role has no direct UPDATE grant on registration_status,
        // reviewed_by, or reviewed_at. This stored procedure performs
        // the narrow rejected -> pending reset on its behalf.
        $stmt = $this->connection->prepare(
            'CALL resubmit_registration(
                :userId, :fullName, :studentNumber, :email,
                :phoneNumber, :defaultContactPref, :password,
                @resubmitted
            )'
        );

        $stmt->execute([
            'userId' => $userId,
            'fullName' => $user->getFullName(),
            'studentNumber' => $user->getStudentNumber(),
            'email' => $user->getEmail(),
            'phoneNumber' => $user->getPhoneNumber(),
            'defaultContactPref' => $user->getDefaultContactPreference(),
            'password' => $user->getPassword()
        ]);

        $result = $this->connection->query('SELECT @resubmitted AS resubmitted');
        $row = $result->fetch(PDO::FETCH_ASSOC);
        return (bool) ($row['resubmitted'] ?? false);
    }

    public function updateRegistrationStatus(int $userId, string $status, int $reviewedBy): bool {
        $stmt = $this->connection->prepare(
            'UPDATE users
            SET registration_status = :status,
                reviewed_by = :reviewedBy,
                reviewed_at = CURRENT_TIMESTAMP
            WHERE user_id = :userId AND registration_status = \'pending\''
        );

        return $stmt->execute([
            'status' => $status,
            'reviewedBy' => $reviewedBy,
            'userId' => $userId
        ]);
    }

    public function setStudentIdImage(int $userId, string $storageKey, string $mimeType): bool {
        // The public role has no UPDATE grant on student_id_images.user_id,
        // which INSERT ... ON DUPLICATE KEY UPDATE would require. Update the
        // existing row first, then insert when the user has no image yet.
        $stmt = $this->connection->prepare(
            'UPDATE student_id_images
            SET storage_key = :storageKey,
                mime_type = :mimeType,
                created_at = CURRENT_TIMESTAMP
            WHERE user_id = :userId'
        );
        $stmt->execute([
            'userId' => $userId,
            'storageKey' => $storageKey,
            'mimeType' => $mimeType
        ]);

        if ($stmt->rowCount() > 0) {
            return true;
        }

        $stmt = $this->connection->prepare(
            'SELECT 1 FROM student_id_images WHERE user_id = :userId LIMIT 1'
        );
        $stmt->execute(['userId' => $userId]);

        if ($stmt->fetchColumn()) {
            return true;
        }

        $stmt = $this->connection->prepare(
            'INSERT INTO student_id_images (user_id, storage_key, mime_type)
            VALUES (:userId, :storageKey, :mimeType)'
        );

        return $stmt->execute([
            'userId' => $userId,
            'storageKey' => $storageKey,
            'mimeType' => $mimeType
        ]);
    }

    public function getStudentIdImage(int $userId): array|false {
        $stmt = $this->connection->prepare(
            'SELECT user_id, storage_key, mime_type, created_at
            FROM student_id_images
            WHERE user_id = :userId'
        );
        $stmt->execute(['userId' => $userId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function getStudentIdImageWithId(int $userId): array|false {
        $stmt = $this->connection->prepare(
            'SELECT student_id_image_id, user_id, storage_key, mime_type, created_at
            FROM student_id_images
            WHERE user_id = :userId'
        );
        $stmt->execute(['userId' => $userId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function getStorageKeysForUser(int $userId): array {
        $stmt = $this->connection->prepare(
            'SELECT storage_key FROM student_id_images WHERE user_id = :userId1
            UNION
            SELECT lost_report_images.storage_key
            FROM lost_report_images
            INNER JOIN lost_reports ON lost_report_images.report_id = lost_reports.lost_report_id
            WHERE lost_reports.user_id = :userId2
            UNION
            SELECT claim_images.storage_key
            FROM claim_images
            INNER JOIN claims ON claim_images.claim_id = claims.claim_id
            WHERE claims.user_id = :userId3
            UNION
            SELECT claim_evidence_images.storage_key
            FROM claim_evidence_images
            INNER JOIN claim_evidence ON claim_evidence_images.evidence_id = claim_evidence.evidence_id
            INNER JOIN claims ON claim_evidence.claim_id = claims.claim_id
            WHERE claims.user_id = :userId4'
        );
        $stmt->execute([
            'userId1' => $userId,
            'userId2' => $userId,
            'userId3' => $userId,
            'userId4' => $userId,
        ]);

        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function delete(int $userId): bool {
        $stmt = $this->connection->prepare('DELETE FROM users WHERE user_id = :userId');
        $stmt->execute(['userId' => $userId]);

        return $stmt->rowCount() > 0;
    }
}

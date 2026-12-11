<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;
use PDOException;
use RuntimeException;

final class NotificationRepository
{
    public function __construct(
        private PDO $pdo
    ) {
    }

    public function create(array $notification): array
    {
        $payloadJson = null;

        if (array_key_exists('payload', $notification)) {
            $payloadJson = json_encode(
                $notification['payload'],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );

            if ($payloadJson === false) {
                throw new RuntimeException(
                    'Impossible d’encoder les données de la notification.'
                );
            }
        }

        $sql = "
            INSERT INTO notifications (
                user_id,
                hotel_id,
                type,
                title,
                message,
                is_read,
                created_at,
                idempotency_key,
                payload_json
            ) VALUES (
                :user_id,
                :hotel_id,
                :type,
                :title,
                :message,
                0,
                NOW(),
                :idempotency_key,
                :payload_json
            )
        ";

        try {
            $stmt = $this->pdo->prepare($sql);

            $stmt->bindValue(':user_id', (int) $notification['user_id'], PDO::PARAM_INT);
            $stmt->bindValue(':hotel_id', (int) $notification['hotel_id'], PDO::PARAM_INT);
            $stmt->bindValue(':type', $notification['type']);
            $stmt->bindValue(':title', $notification['title']);
            $stmt->bindValue(':message', $notification['message']);
            $stmt->bindValue(':idempotency_key', $notification['idempotency_key']);

            $stmt->bindValue(
                ':payload_json',
                $payloadJson,
                $payloadJson === null ? PDO::PARAM_NULL : PDO::PARAM_STR
            );

            $stmt->execute();

            return [
                'status' => true,
                'skipped' => false,
            ];
        } catch (PDOException $e) {
            // La clé d'idempotence empêche la création d'un doublon.
            if ($e->getCode() === '23000') {
                return [
                    'status' => true,
                    'skipped' => true,
                ];
            }

            throw $e;
        }
    }

    public function listForUser(
        int $userId,
        int $hotelId,
        int $limit,
        ?array $cursor
    ): array {
        $sql = "
            SELECT
                id,
                user_id,
                hotel_id,
                type,
                title,
                message,
                is_read,
                created_at,
                idempotency_key,
                payload_json
            FROM notifications
            WHERE user_id = :user_id
              AND hotel_id = :hotel_id
        ";

        if ($cursor !== null) {
            $sql .= "
                AND (
                    created_at < :cursor_created_at
                    OR (
                        created_at = :cursor_created_at
                        AND id < :cursor_id
                    )
                )
            ";
        }

        $sql .= "
            ORDER BY created_at DESC, id DESC
            LIMIT :query_limit
        ";

        $stmt = $this->pdo->prepare($sql);

        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':hotel_id', $hotelId, PDO::PARAM_INT);

        if ($cursor !== null) {
            $stmt->bindValue(
                ':cursor_created_at',
                $cursor['created_at']
            );

            $stmt->bindValue(
                ':cursor_id',
                (int) $cursor['id'],
                PDO::PARAM_INT
            );
        }

        $stmt->bindValue(
            ':query_limit',
            $limit + 1,
            PDO::PARAM_INT
        );

        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $hasMore = count($rows) > $limit;

        if ($hasMore) {
            $rows = array_slice($rows, 0, $limit);
        }

        $nextCursor = null;

        if ($hasMore && $rows !== []) {
            $lastRow = end($rows);

            $nextCursor = base64_encode(
                json_encode([
                    'created_at' => $lastRow['created_at'],
                    'id' => (int) $lastRow['id'],
                ])
            );
        }

        return [
            'notifications' => array_map(
                [$this, 'normalizeRow'],
                $rows
            ),
            'next_cursor' => $nextCursor,
        ];
    }

    public function countUnread(int $userId, int $hotelId): int
    {
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*)
            FROM notifications
            WHERE user_id = :user_id
              AND hotel_id = :hotel_id
              AND is_read = 0
        ");

        $stmt->execute([
            'user_id' => $userId,
            'hotel_id' => $hotelId,
        ]);

        return (int) $stmt->fetchColumn();
    }

    public function markOneAsRead(
        int $notificationId,
        int $userId,
        int $hotelId
    ): void {
        $stmt = $this->pdo->prepare("
            UPDATE notifications
            SET is_read = 1
            WHERE id = :id
              AND user_id = :user_id
              AND hotel_id = :hotel_id
        ");

        $stmt->execute([
            'id' => $notificationId,
            'user_id' => $userId,
            'hotel_id' => $hotelId,
        ]);
    }

    public function markAllAsRead(int $userId, int $hotelId): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE notifications
            SET is_read = 1
            WHERE user_id = :user_id
              AND hotel_id = :hotel_id
              AND is_read = 0
        ");

        $stmt->execute([
            'user_id' => $userId,
            'hotel_id' => $hotelId,
        ]);
    }

    public function findRoomLabel(int $roomId): ?string
    {
        $stmt = $this->pdo->prepare("
            SELECT room
            FROM rooms
            WHERE id = :room_id
            LIMIT 1
        ");

        $stmt->execute(['room_id' => $roomId]);

        $value = $stmt->fetchColumn();

        return $value !== false ? (string) $value : null;
    }

    public function findWorkerContext(int $workerId): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT
                id AS worker_id,
                user_id,
                hotel_id,
                company_id,
                type_worker_id,
                firstname,
                lastname
            FROM workers
            WHERE id = :worker_id
            LIMIT 1
        ");

        $stmt->execute(['worker_id' => $workerId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function findIncidentContext(int $incidentId): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT
                incidents.id AS incident_id,
                incidents.title,
                incidents.worker_id,
                rooms.id AS room_id,
                rooms.room AS room_label,
                rooms.hotel_id
            FROM incidents
            INNER JOIN rooms
                ON rooms.id = incidents.room_id
            WHERE incidents.id = :incident_id
            LIMIT 1
        ");

        $stmt->execute(['incident_id' => $incidentId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function listActiveWorkersByHotelAndRole(
        int $hotelId,
        int $typeWorkerId,
        ?int $excludeWorkerId = null
    ): array {
        $sql = "
            SELECT id
            FROM workers
            WHERE hotel_id = :hotel_id
              AND type_worker_id = :type_worker_id
              AND is_active = 1
        ";

        if ($excludeWorkerId !== null && $excludeWorkerId > 0) {
            $sql .= " AND id != :exclude_worker_id";
        }

        $sql .= " ORDER BY id ASC";

        $stmt = $this->pdo->prepare($sql);

        $stmt->bindValue(':hotel_id', $hotelId, PDO::PARAM_INT);
        $stmt->bindValue(':type_worker_id', $typeWorkerId, PDO::PARAM_INT);

        if ($excludeWorkerId !== null && $excludeWorkerId > 0) {
            $stmt->bindValue(
                ':exclude_worker_id',
                $excludeWorkerId,
                PDO::PARAM_INT
            );
        }

        $stmt->execute();

        return array_map(
            'intval',
            $stmt->fetchAll(PDO::FETCH_COLUMN)
        );
    }

    private function normalizeRow(array $row): array
    {
        $payload = null;

        if (!empty($row['payload_json'])) {
            $decoded = json_decode($row['payload_json'], true);

            if (json_last_error() === JSON_ERROR_NONE) {
                $payload = $decoded;
            }
        }

        $timestamp = strtotime((string) $row['created_at']);

        return [
            'id' => (int) $row['id'],
            'user_id' => (int) $row['user_id'],
            'hotel_id' => (int) $row['hotel_id'],
            'type' => $row['type'],
            'title' => $row['title'],
            'message' => $row['message'],
            'is_read' => (int) $row['is_read'],
            'created_at' => $timestamp !== false
                ? date(DATE_ATOM, $timestamp)
                : $row['created_at'],
            'idempotency_key' => $row['idempotency_key'],
            'payload_json' => $payload,
        ];
    }
}
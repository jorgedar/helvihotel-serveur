<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

/**
 * Centralise les accès SQL aux absences des employés.
 */
class HolidayRepository
{
    public function __construct(
        private PDO $pdo
    ) {
    }

    public function findWorker(int $workerId): ?array
    {
        $sql = "
            SELECT
                w.id AS worker_id,
                w.lastname,
                w.firstname,
                w.hotel_id,
                w.company_id,
                w.type_worker_id,
                tw.name AS type_worker_name
            FROM workers w
            INNER JOIN typesworker tw ON tw.id = w.type_worker_id
            WHERE w.id = :worker_id
            LIMIT 1
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['worker_id' => $workerId]);

        $worker = $stmt->fetch(PDO::FETCH_ASSOC);

        return $worker ?: null;
    }

    public function findHoliday(int $holidayId): ?array
    {
        $sql = "
            SELECT
                id AS holiday_id,
                worker_id,
                hotel_id,
                start_date,
                end_date,
                type,
                created_by,
                created_at
            FROM holidays
            WHERE id = :holiday_id
            LIMIT 1
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['holiday_id' => $holidayId]);

        $holiday = $stmt->fetch(PDO::FETCH_ASSOC);

        return $holiday ?: null;
    }

    public function findByHotel(int $hotelId): array
    {
        $sql = "
            SELECT
                w.id AS worker_id,
                w.lastname,
                w.firstname,
                tw.id AS type_worker_id,
                tw.name AS type_worker_name,
                h.id AS holiday_id,
                h.worker_id,
                h.hotel_id,
                h.start_date,
                h.end_date,
                h.type,
                h.created_by,
                h.created_at
            FROM holidays h
            INNER JOIN workers w
                ON w.id = h.worker_id
                AND w.hotel_id = h.hotel_id
            INNER JOIN typesworker tw
                ON tw.id = w.type_worker_id
            WHERE h.hotel_id = :hotel_id
            ORDER BY
                h.start_date ASC,
                w.lastname ASC,
                w.firstname ASC
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['hotel_id' => $hotelId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findByWorker(int $workerId): array
    {
        $sql = "
            SELECT
                id AS holiday_id,
                worker_id,
                hotel_id,
                start_date,
                end_date,
                type,
                created_by,
                created_at
            FROM holidays
            WHERE worker_id = :worker_id
            ORDER BY start_date ASC
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['worker_id' => $workerId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findActiveHousekeepersWithHolidays(int $hotelId): array
    {
        $sql = "
            SELECT
                w.id AS worker_id,
                w.lastname,
                w.firstname
            FROM workers w
            WHERE w.hotel_id = :hotel_id
              AND w.type_worker_id = 3
              AND w.is_active = 1
            ORDER BY w.lastname ASC, w.firstname ASC
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['hotel_id' => $hotelId]);

        $workers = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (!$workers) {
            return [];
        }

        $stmtHolidays = $this->pdo->prepare("
            SELECT
                id AS holiday_id,
                start_date,
                end_date,
                type,
                created_by,
                created_at
            FROM holidays
            WHERE hotel_id = :hotel_id
              AND worker_id = :worker_id
            ORDER BY start_date ASC
        ");

        foreach ($workers as &$worker) {
            $stmtHolidays->execute([
                'hotel_id' => $hotelId,
                'worker_id' => (int) $worker['worker_id'],
            ]);

            $worker['holidays'] = $stmtHolidays->fetchAll(PDO::FETCH_ASSOC);
        }

        unset($worker);

        return $workers;
    }

    public function create(array $data): int
    {
        $sql = "
            INSERT INTO holidays (
                worker_id,
                hotel_id,
                start_date,
                end_date,
                type,
                created_by
            ) VALUES (
                :worker_id,
                :hotel_id,
                :start_date,
                :end_date,
                :type,
                :created_by
            )
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'worker_id' => $data['worker_id'],
            'hotel_id' => $data['hotel_id'],
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'type' => $data['type'],
            'created_by' => $data['created_by'],
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $holidayId, array $data): bool
    {
        $sql = "
            UPDATE holidays
            SET
                worker_id = :worker_id,
                hotel_id = :hotel_id,
                start_date = :start_date,
                end_date = :end_date,
                type = :type
            WHERE id = :holiday_id
        ";

        $stmt = $this->pdo->prepare($sql);

        return $stmt->execute([
            'worker_id' => $data['worker_id'],
            'hotel_id' => $data['hotel_id'],
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'type' => $data['type'],
            'holiday_id' => $holidayId,
        ]);
    }

    public function delete(int $holidayId): bool
    {
        $stmt = $this->pdo->prepare("
            DELETE FROM holidays
            WHERE id = :holiday_id
        ");

        $stmt->execute(['holiday_id' => $holidayId]);

        return $stmt->rowCount() > 0;
    }
}
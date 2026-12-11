<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/**
 * Centralise les accès SQL au planning quotidien des chambres.
 */
final class PlanningRepository
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getConnection();
    }

    public function getPdo(): PDO
    {
        return $this->pdo;
    }

    public function hotelExists(int $hotelId): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT 1 FROM hotels WHERE id = :hotel_id LIMIT 1'
        );
        $stmt->execute(['hotel_id' => $hotelId]);

        return (bool) $stmt->fetchColumn();
    }

    public function findRoomHotelId(int $roomId): ?int
    {
        $stmt = $this->pdo->prepare(
            'SELECT hotel_id FROM rooms WHERE id = :room_id LIMIT 1'
        );
        $stmt->execute(['room_id' => $roomId]);

        $value = $stmt->fetchColumn();

        return $value !== false ? (int) $value : null;
    }

    /**
     * Retourne l'état actuel de la chambre.
     * À distinguer de planning.state_room_id, qui conserve
     * l'état de la chambre au moment de la création du planning.
     */
    public function findRoomState(int $roomId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, hotel_id, state_room_id
             FROM rooms
             WHERE id = :room_id
             LIMIT 1'
        );
        $stmt->execute(['room_id' => $roomId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function findWorker(int $workerId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT
                id,
                id AS worker_id,
                firstname,
                lastname,
                hotel_id,
                company_id,
                type_worker_id,
                is_active
             FROM workers
             WHERE id = :worker_id
             LIMIT 1'
        );
        $stmt->execute(['worker_id' => $workerId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function findPlanningById(int $planningId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT *
             FROM planning
             WHERE id = :planning_id
             LIMIT 1'
        );
        $stmt->execute(['planning_id' => $planningId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function findPlanningByIdForUpdate(int $planningId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT *
             FROM planning
             WHERE id = :planning_id
             LIMIT 1
             FOR UPDATE'
        );
        $stmt->execute(['planning_id' => $planningId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Les indicateurs room_business_status correspondent à l'état métier
     * actuellement enregistré. Cette table ne contient pas d'historique
     * par date ; le paramètre date sert aux autres données du planning.
     */
    public function findBusinessRoomsForPlanning(
        int $hotelId,
        string $date
    ): array {
        $sql = "
            SELECT
                r.id AS room_id,
                r.room,
                r.hotel_id,
                r.building_id,
                r.floor_id,
                r.state_room_id,
                rbs.has_checkout_today,
                rbs.has_arrival_today,
                rbs.has_arrival_tomorrow,
                rbs.is_stayover,
                rbs.occupancy_status
            FROM rooms r
            INNER JOIN room_business_status rbs
                ON rbs.hotel_id = r.hotel_id
               AND rbs.room_id = r.id
            WHERE r.hotel_id = :hotel_id
              AND (
                    rbs.has_checkout_today = 1
                    OR rbs.has_arrival_today = 1
                    OR rbs.is_stayover = 1
                    OR LOWER(TRIM(rbs.occupancy_status)) = 'occupied'
              )
            ORDER BY r.building_id, r.floor_id, r.room
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['hotel_id' => $hotelId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findExistingPlanning(
        int $hotelId,
        string $date,
        bool $forUpdate = false
    ): array {
        $sql = "
            SELECT
                p.id,
                p.id AS planning_id,
                p.hotel_id,
                p.date,
                p.created_at,
                p.created_by,
                p.room_id,
                p.worker_id,
                p.state_room_id,
                r.room,
                r.building_id,
                r.floor_id,
                r.state_room_id AS current_room_state_id,
                w.firstname,
                w.lastname,
                w.type_worker_id,
                w.is_active,
                sr.name AS state_room_name
            FROM planning p
            INNER JOIN rooms r
                ON r.hotel_id = p.hotel_id
               AND r.id = p.room_id
            INNER JOIN workers w
                ON w.hotel_id = p.hotel_id
               AND w.id = p.worker_id
            LEFT JOIN statesroom sr
                ON sr.id = r.state_room_id
            WHERE p.hotel_id = :hotel_id
              AND p.date = :planning_date
            ORDER BY r.building_id, r.floor_id, r.room
        ";

        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'hotel_id' => $hotelId,
            'planning_date' => $date,
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function planningExists(int $hotelId, string $date): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT 1
             FROM planning
             WHERE hotel_id = :hotel_id
               AND date = :planning_date
             LIMIT 1'
        );
        $stmt->execute([
            'hotel_id' => $hotelId,
            'planning_date' => $date,
        ]);

        return (bool) $stmt->fetchColumn();
    }

    public function findAvailableWorkersForPlanning(
        int $hotelId,
        string $date
    ): array {
        $sql = "
            SELECT
                w.id,
                w.id AS worker_id,
                w.firstname,
                w.lastname,
                w.hotel_id,
                w.type_worker_id,
                w.is_active
            FROM workers w
            WHERE w.hotel_id = :hotel_id
              AND w.type_worker_id = 3
              AND w.is_active = 1
              AND NOT EXISTS (
                    SELECT 1
                    FROM holidays h
                    WHERE h.hotel_id = w.hotel_id
                      AND h.worker_id = w.id
                      AND h.start_date <= :holiday_start
                      AND h.end_date >= :holiday_end
              )
            ORDER BY w.lastname ASC, w.firstname ASC
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'hotel_id' => $hotelId,
            'holiday_start' => $date,
            'holiday_end' => $date,
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function workerHasHoliday(
        int $workerId,
        int $hotelId,
        string $date
    ): bool {
        $sql = "
            SELECT 1
            FROM holidays
            WHERE worker_id = :worker_id
              AND hotel_id = :hotel_id
              AND start_date <= :holiday_start
              AND end_date >= :holiday_end
            LIMIT 1
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'worker_id' => $workerId,
            'hotel_id' => $hotelId,
            'holiday_start' => $date,
            'holiday_end' => $date,
        ]);

        return (bool) $stmt->fetchColumn();
    }

    public function findPlanningByRoomAndDate(
        int $roomId,
        string $date
    ): ?array {
        $sql = "
            SELECT
                p.*,
                w.firstname,
                w.lastname
            FROM planning p
            INNER JOIN workers w
                ON w.hotel_id = p.hotel_id
               AND w.id = p.worker_id
            WHERE p.room_id = :room_id
              AND p.date = :planning_date
            LIMIT 1
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'room_id' => $roomId,
            'planning_date' => $date,
        ]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function findPlanningByRoomAndDateForUpdate(
        int $hotelId,
        int $roomId,
        string $date
    ): ?array {
        $stmt = $this->pdo->prepare(
            'SELECT *
             FROM planning
             WHERE hotel_id = :hotel_id
               AND room_id = :room_id
               AND date = :planning_date
             LIMIT 1
             FOR UPDATE'
        );
        $stmt->execute([
            'hotel_id' => $hotelId,
            'room_id' => $roomId,
            'planning_date' => $date,
        ]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function insertAssignment(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO planning (
                hotel_id,
                date,
                created_by,
                room_id,
                worker_id,
                state_room_id
             ) VALUES (
                :hotel_id,
                :planning_date,
                :created_by,
                :room_id,
                :worker_id,
                :state_room_id
             )'
        );

        $stmt->execute([
            'hotel_id' => $data['hotel_id'],
            'planning_date' => $data['date'],
            'created_by' => $data['created_by'],
            'room_id' => $data['room_id'],
            'worker_id' => $data['worker_id'],
            'state_room_id' => $data['state_room_id'],
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function updateWorker(int $planningId, int $workerId): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE planning
             SET worker_id = :worker_id
             WHERE id = :planning_id'
        );

        return $stmt->execute([
            'worker_id' => $workerId,
            'planning_id' => $planningId,
        ]);
    }

    public function deletePlanningByIds(array $planningIds): int
    {
        $planningIds = array_values(array_unique(array_filter(
            array_map('intval', $planningIds),
            static fn(int $id): bool => $id > 0
        )));

        if ($planningIds === []) {
            return 0;
        }

        $placeholders = implode(',', array_fill(0, count($planningIds), '?'));

        $stmt = $this->pdo->prepare(
            "DELETE FROM planning WHERE id IN ({$placeholders})"
        );
        $stmt->execute($planningIds);

        return $stmt->rowCount();
    }

    /**
     * Construit les sous-requêtes de contexte de réservation.
     * Chaque occurrence de date possède son propre paramètre PDO :
     * les paramètres nommés répétés ne sont pas fiables avec les
     * préparations natives MySQL.
     */
    private function buildReservationContextSelect(
        string $roomAlias
    ): string {
        return "
            (
                SELECT rri.start_date
                FROM room_reservation_imports rri
                WHERE rri.hotel_id = {$roomAlias}.hotel_id
                  AND rri.room_id = {$roomAlias}.id
                  AND rri.start_date <= :reservation_date_1
                  AND rri.end_date > :reservation_date_2
                ORDER BY rri.start_date DESC, rri.id DESC
                LIMIT 1
            ) AS active_reservation_start_date,
            (
                SELECT rri.end_date
                FROM room_reservation_imports rri
                WHERE rri.hotel_id = {$roomAlias}.hotel_id
                  AND rri.room_id = {$roomAlias}.id
                  AND rri.start_date <= :reservation_date_3
                  AND rri.end_date > :reservation_date_4
                ORDER BY rri.start_date DESC, rri.id DESC
                LIMIT 1
            ) AS active_reservation_end_date,
            (
                SELECT rri.reservation_external_id
                FROM room_reservation_imports rri
                WHERE rri.hotel_id = {$roomAlias}.hotel_id
                  AND rri.room_id = {$roomAlias}.id
                  AND rri.start_date <= :reservation_date_5
                  AND rri.end_date > :reservation_date_6
                ORDER BY rri.start_date DESC, rri.id DESC
                LIMIT 1
            ) AS current_reservation_external_id,
            (
                SELECT MIN(rri.start_date)
                FROM room_reservation_imports rri
                WHERE rri.hotel_id = {$roomAlias}.hotel_id
                  AND rri.room_id = {$roomAlias}.id
                  AND rri.start_date > :reservation_date_7
            ) AS next_arrival_date
        ";
    }

    private function reservationParams(string $date): array
    {
        return [
            'reservation_date_1' => $date,
            'reservation_date_2' => $date,
            'reservation_date_3' => $date,
            'reservation_date_4' => $date,
            'reservation_date_5' => $date,
            'reservation_date_6' => $date,
            'reservation_date_7' => $date,
        ];
    }

    public function findPlanningDayHotel(int $hotelId, string $date): array
    {
        $reservation = $this->buildReservationContextSelect('r');

        $sql = "
            SELECT
                p.id AS planning_id,
                p.hotel_id,
                p.date,
                p.created_at,
                p.created_by,
                p.room_id,
                p.worker_id,
                p.state_room_id AS planning_state_room_id,
                r.room,
                r.capacity,
                r.description,
                r.floor_id,
                r.building_id,
                r.state_room_id,
                b.id AS joined_building_id,
                b.name AS building_name,
                f.id AS joined_floor_id,
                f.floor,
                w.firstname,
                w.lastname,
                w.type_worker_id,
                sr.name AS state_room_name,
                rbs.has_checkout_today,
                rbs.has_arrival_today,
                rbs.has_arrival_tomorrow,
                rbs.is_stayover,
                rbs.occupancy_status,
                {$reservation}
            FROM planning p
            INNER JOIN rooms r
                ON r.hotel_id = p.hotel_id
               AND r.id = p.room_id
            INNER JOIN buildings b
                ON b.hotel_id = r.hotel_id
               AND b.id = r.building_id
            INNER JOIN floors f
                ON f.hotel_id = r.hotel_id
               AND f.building_id = r.building_id
               AND f.id = r.floor_id
            INNER JOIN workers w
                ON w.hotel_id = p.hotel_id
               AND w.id = p.worker_id
            LEFT JOIN statesroom sr
                ON sr.id = r.state_room_id
            LEFT JOIN room_business_status rbs
                ON rbs.hotel_id = r.hotel_id
               AND rbs.room_id = r.id
            WHERE p.hotel_id = :hotel_id
              AND p.date = :planning_date
            ORDER BY b.id, f.floor, w.lastname, w.firstname, r.room
        ";

        $params = array_merge(
            $this->reservationParams($date),
            [
                'hotel_id' => $hotelId,
                'planning_date' => $date,
            ]
        );

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findPlanningDayWorker(int $workerId, string $date): array
    {
        $reservation = $this->buildReservationContextSelect('r');

        $sql = "
            SELECT
                p.id AS planning_id,
                p.hotel_id,
                p.date,
                p.room_id,
                p.worker_id,
                r.room,
                r.capacity,
                r.description,
                r.floor_id,
                r.building_id,
                r.state_room_id,
                b.id AS building_id,
                b.name AS building_name,
                f.id AS joined_floor_id,
                f.floor,
                sr.name AS state_room_name,
                rbs.has_checkout_today,
                rbs.has_arrival_today,
                rbs.has_arrival_tomorrow,
                rbs.is_stayover,
                rbs.occupancy_status,
                {$reservation}
            FROM planning p
            INNER JOIN rooms r
                ON r.hotel_id = p.hotel_id
               AND r.id = p.room_id
            INNER JOIN buildings b
                ON b.hotel_id = r.hotel_id
               AND b.id = r.building_id
            INNER JOIN floors f
                ON f.hotel_id = r.hotel_id
               AND f.building_id = r.building_id
               AND f.id = r.floor_id
            LEFT JOIN statesroom sr
                ON sr.id = r.state_room_id
            LEFT JOIN room_business_status rbs
                ON rbs.hotel_id = r.hotel_id
               AND rbs.room_id = r.id
            WHERE p.worker_id = :worker_id
              AND p.date = :planning_date
            ORDER BY b.id, f.floor, r.room
        ";

        $params = array_merge(
            $this->reservationParams($date),
            [
                'worker_id' => $workerId,
                'planning_date' => $date,
            ]
        );

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findPlanningDayHotelGroupedByBuilding(
        int $hotelId,
        string $date
    ): array {
        $reservation = $this->buildReservationContextSelect('r');

        $sql = "
            SELECT
                p.id AS planning_id,
                p.hotel_id,
                p.date,
                p.room_id,
                p.worker_id,
                r.room,
                r.capacity,
                r.description,
                r.floor_id,
                r.building_id,
                r.state_room_id,
                b.id AS joined_building_id,
                b.name AS building_name,
                f.id AS joined_floor_id,
                f.floor,
                w.firstname,
                w.lastname,
                sr.name AS state_room_name,
                rbs.has_checkout_today,
                rbs.has_arrival_today,
                rbs.has_arrival_tomorrow,
                rbs.is_stayover,
                rbs.occupancy_status,
                {$reservation},
                i.id AS incident_id,
                i.title AS incident_title,
                i.state_id AS state_incident_id
            FROM planning p
            INNER JOIN rooms r
                ON r.hotel_id = p.hotel_id
               AND r.id = p.room_id
            INNER JOIN buildings b
                ON b.hotel_id = r.hotel_id
               AND b.id = r.building_id
            INNER JOIN floors f
                ON f.hotel_id = r.hotel_id
               AND f.building_id = r.building_id
               AND f.id = r.floor_id
            INNER JOIN workers w
                ON w.hotel_id = p.hotel_id
               AND w.id = p.worker_id
            LEFT JOIN statesroom sr
                ON sr.id = r.state_room_id
            LEFT JOIN room_business_status rbs
                ON rbs.hotel_id = r.hotel_id
               AND rbs.room_id = r.id
            LEFT JOIN incidents i
                ON i.hotel_id = r.hotel_id
               AND i.room_id = r.id
               AND i.state_id <> 5
            WHERE p.hotel_id = :hotel_id
              AND p.date = :planning_date
            ORDER BY b.id, f.floor, r.room, i.created_at, i.id
        ";

        $params = array_merge(
            $this->reservationParams($date),
            [
                'hotel_id' => $hotelId,
                'planning_date' => $date,
            ]
        );

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findRoomsInOutPlanningDayByStatus(
        int $hotelId,
        string $date
    ): array {
        $reservation = $this->buildReservationContextSelect('r');

        $sql = "
            SELECT
                r.id AS room_id,
                r.room,
                r.capacity,
                r.description,
                r.hotel_id,
                r.building_id,
                r.floor_id,
                r.state_room_id,
                b.name AS building_name,
                f.floor,
                sr.name AS state_room_name,
                rbs.has_checkout_today,
                rbs.has_arrival_today,
                rbs.has_arrival_tomorrow,
                rbs.is_stayover,
                rbs.occupancy_status,
                {$reservation},
                p.id AS planning_id,
                p.worker_id,
                w.firstname,
                w.lastname,
                i.id AS incident_id,
                i.title AS incident_title,
                i.state_id AS state_incident_id
            FROM rooms r
            INNER JOIN buildings b
                ON b.hotel_id = r.hotel_id
               AND b.id = r.building_id
            INNER JOIN floors f
                ON f.hotel_id = r.hotel_id
               AND f.building_id = r.building_id
               AND f.id = r.floor_id
            LEFT JOIN statesroom sr
                ON sr.id = r.state_room_id
            LEFT JOIN room_business_status rbs
                ON rbs.hotel_id = r.hotel_id
               AND rbs.room_id = r.id
            LEFT JOIN planning p
                ON p.hotel_id = r.hotel_id
               AND p.room_id = r.id
               AND p.date = :planning_date
            LEFT JOIN workers w
                ON w.hotel_id = p.hotel_id
               AND w.id = p.worker_id
            LEFT JOIN incidents i
                ON i.hotel_id = r.hotel_id
               AND i.room_id = r.id
               AND i.state_id <> 5
            WHERE r.hotel_id = :hotel_id
            ORDER BY b.id, f.floor, r.room, i.created_at, i.id
        ";

        $params = array_merge(
            $this->reservationParams($date),
            [
                'planning_date' => $date,
                'hotel_id' => $hotelId,
            ]
        );

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findRoomsOutsidePlanning(
        int $hotelId,
        string $date
    ): array {
        $sql = "
            SELECT
                r.id AS room_id,
                r.room,
                r.capacity,
                r.description,
                r.hotel_id,
                r.building_id,
                r.floor_id,
                r.state_room_id,
                b.name AS building_name,
                f.floor,
                sr.name AS state_room_name
            FROM rooms r
            INNER JOIN buildings b
                ON b.hotel_id = r.hotel_id
               AND b.id = r.building_id
            INNER JOIN floors f
                ON f.hotel_id = r.hotel_id
               AND f.building_id = r.building_id
               AND f.id = r.floor_id
            LEFT JOIN statesroom sr
                ON sr.id = r.state_room_id
            LEFT JOIN planning p
                ON p.hotel_id = r.hotel_id
               AND p.room_id = r.id
               AND p.date = :planning_date
            WHERE r.hotel_id = :hotel_id
              AND p.id IS NULL
            ORDER BY r.state_room_id, b.id, f.floor, r.room
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'hotel_id' => $hotelId,
            'planning_date' => $date,
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findWorkersDayPlanningHotel(
        int $hotelId,
        string $date
    ): array {
        $sql = "
            SELECT DISTINCT
                w.id AS worker_id,
                w.firstname,
                w.lastname,
                w.type_worker_id,
                w.is_active
            FROM planning p
            INNER JOIN workers w
                ON w.hotel_id = p.hotel_id
               AND w.id = p.worker_id
            WHERE p.hotel_id = :hotel_id
              AND p.date = :planning_date
              AND w.type_worker_id = 3
              AND w.is_active = 1
              AND NOT EXISTS (
                    SELECT 1
                    FROM holidays h
                    WHERE h.hotel_id = w.hotel_id
                      AND h.worker_id = w.id
                      AND h.start_date <= :holiday_start
                      AND h.end_date >= :holiday_end
              )
            ORDER BY w.lastname, w.firstname
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'hotel_id' => $hotelId,
            'planning_date' => $date,
            'holiday_start' => $date,
            'holiday_end' => $date,
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findRoomsByWorkerPlanning(
        int $workerId,
        string $date
    ): array {
        $sql = "
            SELECT
                p.id AS planning_id,
                p.hotel_id,
                p.date,
                p.room_id,
                p.worker_id,
                p.state_room_id AS planning_state_room_id,
                r.room,
                r.state_room_id,
                sr.name AS state_room_name,
                r.building_id,
                r.floor_id
            FROM planning p
            INNER JOIN rooms r
                ON r.hotel_id = p.hotel_id
               AND r.id = p.room_id
            LEFT JOIN statesroom sr
                ON sr.id = r.state_room_id
            WHERE p.worker_id = :worker_id
              AND p.date = :planning_date
            ORDER BY r.building_id, r.floor_id, r.room
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'worker_id' => $workerId,
            'planning_date' => $date,
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
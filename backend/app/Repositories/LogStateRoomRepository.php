<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

final class LogStateRoomRepository
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::getConnection();
    }

    /**
     * Récupère l'hôtel auquel appartient une chambre.
     */
    public function findHotelIdByRoom(int $roomId): ?int
    {
        $sql = "
            SELECT hotel_id
            FROM rooms
            WHERE id = :room_id
            LIMIT 1
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['room_id' => $roomId]);

        $hotelId = $stmt->fetchColumn();

        return $hotelId !== false ? (int) $hotelId : null;
    }

    /**
     * Récupère les informations d'une chambre.
     */
    public function findRoom(int $roomId): ?array
    {
        $sql = "
            SELECT
                r.id AS room_id,
                r.room,
                r.capacity,
                r.floor_id,
                r.description,
                r.type_room_id,
                h.id AS hotel_id,
                h.name AS hotel_name,
                b.name AS building_name,
                f.floor,
                tr.name AS type_room_name
            FROM rooms r
            INNER JOIN hotels h ON h.id = r.hotel_id
            INNER JOIN buildings b ON b.id = r.building_id
            INNER JOIN floors f ON f.id = r.floor_id
            INNER JOIN typesroom tr ON tr.id = r.type_room_id
            WHERE r.id = :room_id
            LIMIT 1
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['room_id' => $roomId]);

        $room = $stmt->fetch(PDO::FETCH_ASSOC);

        return $room ?: null;
    }

    /**
     * Historique des changements d'état d'une chambre pour une journée.
     */
    public function findRoomHistory(int $roomId, string $date): array
    {
        $sql = "
            SELECT
                l.id,
                l.timestamp AS created_at,
                r.room,
                os.name AS old_state,
                ns.name AS new_state,
                CONCAT(w.firstname, ' ', w.lastname) AS worker_name
            FROM logstateroom l
            INNER JOIN rooms r
                ON r.id = l.room_id
                AND r.hotel_id = l.hotel_id
            INNER JOIN statesroom os ON os.id = l.old_state_id
            INNER JOIN statesroom ns ON ns.id = l.new_state_id
            LEFT JOIN workers w ON w.id = l.worker_id
            WHERE l.room_id = :room_id
              AND l.timestamp >= :start_date
              AND l.timestamp < :end_date
            ORDER BY l.timestamp DESC
        ";

        $startDate = $date . ' 00:00:00';
        $endDate = date('Y-m-d H:i:s', strtotime($date . ' +1 day'));

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'room_id' => $roomId,
            'start_date' => $startDate,
            'end_date' => $endDate
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Historique des changements d'état de toutes les chambres d'un hôtel
     * pour une journée.
     */
    public function findHotelHistory(int $hotelId, string $date): array
    {
        $sql = "
            SELECT
                l.id,
                l.timestamp,
                r.id AS room_id,
                r.room,
                os.name AS old_state,
                ns.name AS new_state,
                CONCAT(w.firstname, ' ', w.lastname) AS worker_name
            FROM logstateroom l
            INNER JOIN rooms r
                ON r.id = l.room_id
                AND r.hotel_id = l.hotel_id
            INNER JOIN statesroom os ON os.id = l.old_state_id
            INNER JOIN statesroom ns ON ns.id = l.new_state_id
            LEFT JOIN workers w ON w.id = l.worker_id
            WHERE l.hotel_id = :hotel_id
              AND l.timestamp >= :start_date
              AND l.timestamp < :end_date
            ORDER BY l.timestamp DESC
        ";

        $startDate = $date . ' 00:00:00';
        $endDate = date('Y-m-d H:i:s', strtotime($date . ' +1 day'));

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'hotel_id' => $hotelId,
            'start_date' => $startDate,
            'end_date' => $endDate
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
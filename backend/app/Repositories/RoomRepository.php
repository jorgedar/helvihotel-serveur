<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

final class RoomRepository
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getConnection();
    }

    /**
     * Construit les sous-requêtes permettant de récupérer
     * le contexte de réservation d'une chambre.
     */
    private function buildReservationContextSelect(
        string $roomAlias,
        string $dateExpression = 'CURDATE()'
    ): string {
        return "
            (
                SELECT rri.start_date
                FROM room_reservation_imports rri
                WHERE rri.hotel_id = {$roomAlias}.hotel_id
                  AND rri.room_id = {$roomAlias}.id
                  AND rri.start_date <= {$dateExpression}
                  AND rri.end_date > {$dateExpression}
                ORDER BY rri.start_date DESC, rri.id DESC
                LIMIT 1
            ) AS active_reservation_start_date,

            (
                SELECT rri.end_date
                FROM room_reservation_imports rri
                WHERE rri.hotel_id = {$roomAlias}.hotel_id
                  AND rri.room_id = {$roomAlias}.id
                  AND rri.start_date <= {$dateExpression}
                  AND rri.end_date > {$dateExpression}
                ORDER BY rri.start_date DESC, rri.id DESC
                LIMIT 1
            ) AS active_reservation_end_date,

            (
                SELECT rri.reservation_external_id
                FROM room_reservation_imports rri
                WHERE rri.hotel_id = {$roomAlias}.hotel_id
                  AND rri.room_id = {$roomAlias}.id
                  AND rri.start_date <= {$dateExpression}
                  AND rri.end_date > {$dateExpression}
                ORDER BY rri.start_date DESC, rri.id DESC
                LIMIT 1
            ) AS current_reservation_external_id,

            (
                SELECT MIN(rri.start_date)
                FROM room_reservation_imports rri
                WHERE rri.hotel_id = {$roomAlias}.hotel_id
                  AND rri.room_id = {$roomAlias}.id
                  AND rri.start_date > {$dateExpression}
            ) AS next_arrival_date
        ";
    }

    public function findByHotel(int $hotelId): array
    {
        $reservationContextSelect = $this->buildReservationContextSelect('rooms');

        $sql = "
            SELECT
                rooms.id AS room_id,
                rooms.room,
                rooms.capacity,
                rooms.description,
                rooms.floor_id,
                rooms.state_room_id,
                rooms.type_room_id,
                typesroom.id AS joined_type_room_id,
                typesroom.name AS type_room_name,
                floors.id AS joined_floor_id,
                floors.floor,
                buildings.id AS building_id,
                buildings.name AS building_name,
                statesroom.id AS joined_state_room_id,
                statesroom.name AS state_room_name,
                rbs.has_checkout_today,
                rbs.has_arrival_today,
                rbs.has_arrival_tomorrow,
                rbs.is_stayover,
                rbs.occupancy_status,
                {$reservationContextSelect}
            FROM rooms
            LEFT JOIN typesroom
                ON rooms.type_room_id = typesroom.id
            LEFT JOIN statesroom
                ON rooms.state_room_id = statesroom.id
            LEFT JOIN floors
                ON rooms.floor_id = floors.id
            LEFT JOIN buildings
                ON floors.building_id = buildings.id
            LEFT JOIN room_business_status rbs
                ON rbs.room_id = rooms.id
                AND rbs.hotel_id = rooms.hotel_id
            WHERE rooms.hotel_id = :hotel_id
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':hotel_id', $hotelId, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findByHotelGroupedByBuilding(int $hotelId): array
    {
        $reservationContextSelect = $this->buildReservationContextSelect('r');

        $sql = "
            SELECT
                b.id AS building_id,
                b.name AS building_name,
                f.id AS floor_id,
                f.floor,
                r.id AS room_id,
                r.room,
                r.capacity,
                r.description,
                tr.name AS type_room_name,
                sr.id AS state_room_id,
                sr.name AS state_room_name,
                rbs.has_checkout_today,
                rbs.has_arrival_today,
                rbs.has_arrival_tomorrow,
                rbs.is_stayover,
                rbs.occupancy_status,
                {$reservationContextSelect},
                i.id AS incident_id,
                i.title AS incident_title,
                i.id AS state_incident_id
            FROM rooms r
            INNER JOIN floors f
                ON r.floor_id = f.id
            INNER JOIN buildings b
                ON r.building_id = b.id
            LEFT JOIN typesroom tr
                ON r.type_room_id = tr.id
            LEFT JOIN statesroom sr
                ON r.state_room_id = sr.id
            LEFT JOIN room_business_status rbs
                ON rbs.room_id = r.id
                AND rbs.hotel_id = r.hotel_id
            LEFT JOIN incidents i
                ON i.room_id = r.id
            WHERE r.hotel_id = :hotel_id
            ORDER BY b.id, f.floor, r.room
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':hotel_id', $hotelId, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
    * Retourne l'identifiant de l'hôtel auquel appartient une chambre.
    */
    public function findHotelIdByRoomId(int $roomId): ?int
    {
        $sql = '
            SELECT hotel_id
            FROM rooms
            WHERE id = :room_id
            LIMIT 1
        ';

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':room_id', $roomId, PDO::PARAM_INT);
        $stmt->execute();

        $hotelId = $stmt->fetchColumn();

        return $hotelId === false ? null : (int) $hotelId;
    }

    public function findByBuilding(int $buildingId): array
    {
        $reservationContextSelect = $this->buildReservationContextSelect('rooms');

        $sql = "
            SELECT
                rooms.id AS room_id,
                rooms.room,
                rooms.capacity,
                rooms.description,
                rooms.floor_id,
                floors.floor,
                typesroom.name AS type_room_name,
                statesroom.name AS state_room_name,
                rbs.has_checkout_today,
                rbs.has_arrival_today,
                rbs.has_arrival_tomorrow,
                rbs.is_stayover,
                rbs.occupancy_status,
                {$reservationContextSelect}
            FROM rooms
            INNER JOIN floors
                ON rooms.floor_id = floors.id
            LEFT JOIN typesroom
                ON rooms.type_room_id = typesroom.id
            LEFT JOIN statesroom
                ON rooms.state_room_id = statesroom.id
            LEFT JOIN room_business_status rbs
                ON rbs.room_id = rooms.id
                AND rbs.hotel_id = rooms.hotel_id
            WHERE rooms.building_id = :building_id
            ORDER BY floors.floor, rooms.room
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':building_id', $buildingId, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findByFloor(int $floorId): array
    {
        $reservationContextSelect = $this->buildReservationContextSelect('rooms');

        $sql = "
            SELECT
                rooms.id AS room_id,
                rooms.room,
                rooms.capacity,
                rooms.description,
                rooms.floor_id,
                rooms.state_room_id,
                rooms.type_room_id,
                typesroom.id AS joined_type_room_id,
                typesroom.name AS type_room_name,
                floors.id AS joined_floor_id,
                floors.floor,
                statesroom.id AS joined_state_room_id,
                statesroom.name AS state_room_name,
                rbs.has_checkout_today,
                rbs.has_arrival_today,
                rbs.has_arrival_tomorrow,
                rbs.is_stayover,
                rbs.occupancy_status,
                {$reservationContextSelect}
            FROM rooms
            LEFT JOIN typesroom
                ON rooms.type_room_id = typesroom.id
            LEFT JOIN statesroom
                ON rooms.state_room_id = statesroom.id
            LEFT JOIN floors
                ON rooms.floor_id = floors.id
            LEFT JOIN room_business_status rbs
                ON rbs.room_id = rooms.id
                AND rbs.hotel_id = rooms.hotel_id
            WHERE rooms.floor_id = :floor_id
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':floor_id', $floorId, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findDetails(int $roomId): ?array
    {
        $reservationContextSelect = $this->buildReservationContextSelect('r');

        $sql = "
            SELECT
                r.id,
                r.room,
                r.capacity,
                r.description,
                r.floor_id,
                h.id AS hotel_id,
                h.name AS hotel_name,
                buildings.id AS building_id,
                buildings.name AS building_name,
                floors.id AS floor_id,
                floors.floor,
                sr.id AS state_room_id,
                sr.name AS state_room_name,
                tr.id AS type_room_id,
                tr.name AS type_room_name,
                rbs.has_checkout_today,
                rbs.has_arrival_today,
                rbs.has_arrival_tomorrow,
                rbs.is_stayover,
                rbs.occupancy_status,
                {$reservationContextSelect}
            FROM rooms r
            INNER JOIN hotels h
                ON r.hotel_id = h.id
            INNER JOIN buildings
                ON r.building_id = buildings.id
            INNER JOIN floors
                ON r.floor_id = floors.id
            INNER JOIN statesroom sr
                ON r.state_room_id = sr.id
            INNER JOIN typesroom tr
                ON r.type_room_id = tr.id
            LEFT JOIN room_business_status rbs
                ON rbs.room_id = r.id
                AND rbs.hotel_id = r.hotel_id
            WHERE r.id = :room_id
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':room_id', $roomId, PDO::PARAM_INT);
        $stmt->execute();

        $room = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$room) {
            return null;
        }

        $sqlOptions = "
            SELECT
                oroom.id,
                oroom.name AS option_name,
                tor.name AS type_option_name
            FROM infosoptionroom ior
            LEFT JOIN optionsroom oroom
                ON ior.option_room_id = oroom.id
            LEFT JOIN typesoptionroom tor
                ON oroom.type_option_room_id = tor.id
            WHERE ior.room_id = :room_id
        ";

        $stmtOptions = $this->pdo->prepare($sqlOptions);
        $stmtOptions->bindValue(':room_id', $roomId, PDO::PARAM_INT);
        $stmtOptions->execute();

        $options = $stmtOptions->fetchAll(PDO::FETCH_ASSOC);

        $sqlIncidents = "
            SELECT
                id,
                created_at,
                type_incident_id,
                state_id,
                worker_id
            FROM incidents
            WHERE room_id = :room_id
        ";

        $stmtIncidents = $this->pdo->prepare($sqlIncidents);
        $stmtIncidents->bindValue(':room_id', $roomId, PDO::PARAM_INT);
        $stmtIncidents->execute();

        $incidents = $stmtIncidents->fetchAll(PDO::FETCH_ASSOC);

        foreach ($incidents as &$incident) {
            $sqlPhotos = "
                SELECT id, photo_url
                FROM photosincident
                WHERE incident_id = :incident_id
            ";

            $stmtPhotos = $this->pdo->prepare($sqlPhotos);
            $stmtPhotos->bindValue(
                ':incident_id',
                (int) $incident['id'],
                PDO::PARAM_INT
            );
            $stmtPhotos->execute();

            $incident['photos'] = $stmtPhotos->fetchAll(PDO::FETCH_ASSOC);
        }
        unset($incident);

        $sqlComments = "
            SELECT id, content, created_at
            FROM comments
            WHERE room_id = :room_id
        ";

        $stmtComments = $this->pdo->prepare($sqlComments);
        $stmtComments->bindValue(':room_id', $roomId, PDO::PARAM_INT);
        $stmtComments->execute();

        $comments = $stmtComments->fetchAll(PDO::FETCH_ASSOC);

        return [
            'room' => $room,
            'options' => $options,
            'incidents' => $incidents,
            'comments' => $comments,
        ];
    }

    public function create(array $data): int
    {
        $sql = "
            INSERT INTO rooms (
                room,
                capacity,
                description,
                created_at,
                floor_id,
                hotel_id,
                building_id,
                state_room_id,
                type_room_id
            )
            VALUES (
                :room,
                :capacity,
                :description,
                NOW(),
                :floor_id,
                :hotel_id,
                :building_id,
                :state_room_id,
                :type_room_id
            )
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':room' => $data['room'],
            ':capacity' => $data['capacity'],
            ':description' => $data['description'] ?? null,
            ':floor_id' => $data['floor_id'],
            ':hotel_id' => $data['hotel_id'],
            ':building_id' => $data['building_id'],
            ':state_room_id' => $data['state_room_id'],
            ':type_room_id' => $data['type_room_id'],
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $roomId, array $data): bool
    {
        $sql = "
            UPDATE rooms
            SET
                room = :room,
                capacity = :capacity,
                description = :description,
                floor_id = :floor_id,
                hotel_id = :hotel_id,
                building_id = :building_id,
                type_room_id = :type_room_id
            WHERE id = :room_id
        ";

        $stmt = $this->pdo->prepare($sql);

        return $stmt->execute([
            ':room_id' => $roomId,
            ':room' => $data['room'],
            ':capacity' => $data['capacity'],
            ':description' => $data['description'] ?? null,
            ':floor_id' => $data['floor_id'],
            ':hotel_id' => $data['hotel_id'],
            ':building_id' => $data['building_id'],
            ':type_room_id' => $data['type_room_id'],
        ]);
    }

    public function delete(int $roomId): bool
    {
        $sql = 'DELETE FROM rooms WHERE id = :room_id';

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':room_id', $roomId, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->rowCount() > 0;
    }

    /**
     * Retourne l'ancien état de la chambre.
     */
    public function findStateId(int $roomId): ?int
    {
        $sql = '
            SELECT state_room_id
            FROM rooms
            WHERE id = :room_id
        ';

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':room_id', $roomId, PDO::PARAM_INT);
        $stmt->execute();

        $stateId = $stmt->fetchColumn();

        return $stateId === false ? null : (int) $stateId;
    }

    
public function updateStateRoom(int $roomId, int $newStateId): bool
{
    $sql = '
        UPDATE rooms
        SET state_room_id = :new_state_id
        WHERE id = :room_id
    ';

    $stmt = $this->pdo->prepare($sql);

    $stmt->bindValue(':new_state_id', $newStateId, PDO::PARAM_INT);
    $stmt->bindValue(':room_id', $roomId, PDO::PARAM_INT);

    $stmt->execute();

    return $stmt->rowCount() > 0;
}
   

    
public function createStateLog(
    int $oldStateId,
    int $newStateId,
    int $roomId,
    int $workerId
): void {
    $sql = "
        INSERT INTO logstateroom (
            old_state_id,
            new_state_id,
            hotel_id,
            room_id,
            worker_id
        )
        SELECT
            :old_state_id,
            :new_state_id,
            r.hotel_id,
            r.id,
            :worker_id
        FROM rooms r
        WHERE r.id = :room_id
    ";

    $stmt = $this->pdo->prepare($sql);

    $stmt->execute([
        ':old_state_id' => $oldStateId,
        ':new_state_id' => $newStateId,
        ':worker_id' => $workerId,
        ':room_id' => $roomId,
    ]);
}


    public function beginTransaction(): void
    {
        $this->pdo->beginTransaction();
    }

    public function commit(): void
    {
        $this->pdo->commit();
    }

    public function rollBack(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }
}
     
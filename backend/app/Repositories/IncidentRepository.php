<?php

namespace App\Repositories;

use PDO;

/**
 * Centralise les accès SQL aux incidents, à leurs historiques et à leurs photos.
 */
class IncidentRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function getPdo(): PDO
    {
        return $this->pdo;
    }

    public function findById(int $incidentId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM incidents WHERE id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $incidentId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function findByIdForUpdate(int $incidentId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM incidents WHERE id = :id FOR UPDATE'
        );
        $stmt->execute(['id' => $incidentId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function findHotelId(int $incidentId): ?int
    {
        $stmt = $this->pdo->prepare(
            'SELECT r.hotel_id
             FROM incidents i
             INNER JOIN rooms r ON r.id = i.room_id
             WHERE i.id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $incidentId]);

        $value = $stmt->fetchColumn();

        return $value !== false ? (int) $value : null;
    }

    public function findRoomHotelId(int $roomId): ?int
    {
        $stmt = $this->pdo->prepare(
            'SELECT hotel_id FROM rooms WHERE id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $roomId]);

        $value = $stmt->fetchColumn();

        return $value !== false ? (int) $value : null;
    }

    public function findWorkerHotelId(int $workerId): ?int
    {
        $stmt = $this->pdo->prepare(
            'SELECT hotel_id FROM workers WHERE id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $workerId]);

        $value = $stmt->fetchColumn();

        return $value !== false ? (int) $value : null;
    }

    public function create(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO incidents
                (title, description, room_id, type_incident_id, state_id, worker_id)
             VALUES
                (:title, :description, :room_id, :type_incident_id, :state_id, :worker_id)'
        );

        $stmt->execute([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'room_id' => $data['room_id'],
            'type_incident_id' => $data['type_incident_id'] ?? null,
            'state_id' => $data['state_id'],
            'worker_id' => $data['worker_id'],
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function updateGeneralInfo(int $incidentId, array $data): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE incidents
             SET title = :title,
                 description = :description,
                 type_incident_id = :type_incident_id
             WHERE id = :id'
        );

        return $stmt->execute([
            'id' => $incidentId,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'type_incident_id' => $data['type_incident_id'] ?? null,
        ]);
    }

    public function updateRoomAndAssignment(
        int $incidentId,
        int $roomId,
        ?int $assignedWorkerId
    ): bool {
        $stmt = $this->pdo->prepare(
            'UPDATE incidents
             SET room_id = :room_id,
                 assigned_worker_id = :assigned_worker_id
             WHERE id = :id'
        );

        return $stmt->execute([
            'id' => $incidentId,
            'room_id' => $roomId,
            'assigned_worker_id' => $assignedWorkerId,
        ]);
    }

    public function updateAssignedWorker(
        int $incidentId,
        ?int $assignedWorkerId
    ): bool {
        $stmt = $this->pdo->prepare(
            'UPDATE incidents
             SET assigned_worker_id = :assigned_worker_id
             WHERE id = :id'
        );

        return $stmt->execute([
            'id' => $incidentId,
            'assigned_worker_id' => $assignedWorkerId,
        ]);
    }

    public function updateState(int $incidentId, int $stateId): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE incidents SET state_id = :state_id WHERE id = :id'
        );

        return $stmt->execute([
            'id' => $incidentId,
            'state_id' => $stateId,
        ]);
    }

    public function createLog(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO logstateincident
                (old_state_id, new_state_id, action_type, comment, incident_id, worker_id)
             VALUES
                (:old_state_id, :new_state_id, :action_type, :comment, :incident_id, :worker_id)'
        );

        $stmt->execute([
            'old_state_id' => $data['old_state_id'] ?? null,
            'new_state_id' => $data['new_state_id'] ?? null,
            'action_type' => $data['action_type'],
            'comment' => $data['comment'] ?? null,
            'incident_id' => $data['incident_id'],
            'worker_id' => $data['worker_id'] ?? null,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function listPhotosByIncidentId(int $incidentId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, photo_url, created_at, incident_id
             FROM photosincident
             WHERE incident_id = :incident_id
             ORDER BY created_at ASC, id ASC'
        );
        $stmt->execute(['incident_id' => $incidentId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function listPhotosByIncidentIds(array $incidentIds): array
    {
        $incidentIds = array_values(array_unique(array_filter(
            array_map('intval', $incidentIds),
            static fn(int $id): bool => $id > 0
        )));

        if ($incidentIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($incidentIds), '?'));

        $stmt = $this->pdo->prepare(
            "SELECT id, photo_url, created_at, incident_id
             FROM photosincident
             WHERE incident_id IN ($placeholders)
             ORDER BY created_at ASC, id ASC"
        );
        $stmt->execute($incidentIds);

        $grouped = [];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $photo) {
            $grouped[(int) $photo['incident_id']][] = $photo;
        }

        return $grouped;
    }

    private function incidentSelect(): string
    {
        return '
            SELECT
                i.id,
                i.title,
                i.description,
                i.created_at,
                i.room_id,
                i.type_incident_id,
                i.state_id,
                i.worker_id,
                i.assigned_worker_id,
                si.name AS state_name,
                ti.name AS type_incident_name,
                r.room,
                r.hotel_id,
                f.id AS floor_id,
                f.floor,
                b.id AS building_id,
                b.name AS building_name,
                h.name AS hotel_name,
                creator.firstname AS creator_firstname,
                creator.lastname AS creator_lastname,
                assigned.firstname AS assigned_firstname,
                assigned.lastname AS assigned_lastname,
                (
                    SELECT l.worker_id
                    FROM logstateincident l
                    WHERE l.incident_id = i.id
                      AND l.worker_id IS NOT NULL
                    ORDER BY l.created_at DESC, l.id DESC
                    LIMIT 1
                ) AS last_action_worker_id,
                (
                    SELECT l.comment
                    FROM logstateincident l
                    WHERE l.incident_id = i.id
                      AND l.new_state_id = 4
                      AND l.comment IS NOT NULL
                      AND l.comment <> \'\'
                    ORDER BY l.created_at DESC, l.id DESC
                    LIMIT 1
                ) AS standby_comment
            FROM incidents i
            INNER JOIN rooms r ON r.id = i.room_id
            INNER JOIN hotels h ON h.id = r.hotel_id
            LEFT JOIN floors f ON f.id = r.floor_id
            LEFT JOIN buildings b ON b.id = r.building_id
            LEFT JOIN statesincident si ON si.id = i.state_id
            LEFT JOIN typesincident ti ON ti.id = i.type_incident_id
            LEFT JOIN workers creator ON creator.id = i.worker_id
            LEFT JOIN workers assigned ON assigned.id = i.assigned_worker_id
        ';
    }

    public function listByHotel(int $hotelId): array
    {
        $sql = $this->incidentSelect() . '
            WHERE r.hotel_id = :hotel_id
            ORDER BY i.state_id ASC, i.created_at DESC, i.id DESC
        ';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['hotel_id' => $hotelId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function listActiveByHotel(int $hotelId): array
    {
        $sql = $this->incidentSelect() . '
            WHERE r.hotel_id = :hotel_id
              AND i.state_id <> 5
            ORDER BY i.state_id ASC, i.created_at DESC, i.id DESC
        ';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['hotel_id' => $hotelId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function listByFloor(int $floorId): array
    {
        $sql = $this->incidentSelect() . '
            WHERE r.floor_id = :floor_id
            ORDER BY i.created_at DESC, i.id DESC
        ';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['floor_id' => $floorId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function listByRoom(int $roomId): array
    {
        $sql = $this->incidentSelect() . '
            WHERE i.room_id = :room_id
            ORDER BY i.state_id ASC, i.created_at ASC, i.id ASC
        ';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['room_id' => $roomId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Conserve le filtre V1 sur incidents.worker_id (créateur),
     * sans le confondre avec assigned_worker_id.
     */
    public function listByCreator(int $workerId): array
    {
        $sql = $this->incidentSelect() . '
            WHERE i.worker_id = :worker_id
            ORDER BY i.created_at DESC, i.id DESC
        ';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['worker_id' => $workerId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function listDetailsById(int $incidentId): ?array
    {
        $sql = $this->incidentSelect() . '
            WHERE i.id = :id
            LIMIT 1
        ';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['id' => $incidentId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function listByTechnicianInProgress(
        int $workerId,
        int $hotelId
    ): array {
        $sql = $this->incidentSelect() . '
            WHERE r.hotel_id = :hotel_id
              AND i.state_id IN (2, 3, 4)
              AND EXISTS (
                  SELECT 1
                  FROM logstateincident l
                  WHERE l.incident_id = i.id
                    AND l.worker_id = :worker_id
              )
            ORDER BY i.created_at ASC, i.id ASC
        ';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'hotel_id' => $hotelId,
            'worker_id' => $workerId,
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function listTechnicianAvailable(
        int $workerId,
        int $hotelId
    ): array {
        $sql = $this->incidentSelect() . '
            WHERE r.hotel_id = :hotel_id
              AND i.state_id = 1
            ORDER BY i.created_at ASC, i.id ASC
        ';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['hotel_id' => $hotelId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function listTechnicianTakenByOthers(
        int $workerId,
        int $hotelId
    ): array {
        $sql = $this->incidentSelect() . '
            WHERE r.hotel_id = :hotel_id
              AND i.state_id IN (2, 3, 4)
              AND NOT EXISTS (
                  SELECT 1
                  FROM logstateincident l
                  WHERE l.incident_id = i.id
                    AND l.worker_id = :worker_id
              )
            ORDER BY i.created_at ASC, i.id ASC
        ';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'hotel_id' => $hotelId,
            'worker_id' => $workerId,
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function listTechnicianRecentCompleted(
        int $workerId,
        int $hotelId
    ): array {
        $sql = $this->incidentSelect() . '
            WHERE r.hotel_id = :hotel_id
              AND i.state_id = 5
              AND EXISTS (
                  SELECT 1
                  FROM logstateincident l
                  WHERE l.incident_id = i.id
                    AND l.worker_id = :worker_id
                    AND l.new_state_id = 5
                    AND l.created_at >= DATE_SUB(NOW(), INTERVAL 60 DAY)
              )
            ORDER BY i.created_at DESC, i.id DESC
        ';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'hotel_id' => $hotelId,
            'worker_id' => $workerId,
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function listByGouvernante(int $hotelId): array
    {
        $sql = $this->incidentSelect() . '
            WHERE r.hotel_id = :hotel_id
              AND i.state_id IN (1, 2, 3, 4, 5)
            ORDER BY i.created_at DESC, i.id DESC
        ';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['hotel_id' => $hotelId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Incidents présents dans les chambres attribuées à un employé
     * pour une date précise du planning.
     */
    public function listByWorkerPlanning(
        int $hotelId,
        int $workerId,
        string $date
    ): array {
        $sql = $this->incidentSelect() . '
            INNER JOIN planning p
                ON p.room_id = i.room_id
               AND p.hotel_id = r.hotel_id
            WHERE p.hotel_id = :hotel_id
              AND p.worker_id = :worker_id
              AND p.date = :date
            ORDER BY b.id ASC, f.id ASC, r.id ASC,
                     i.state_id ASC, i.created_at ASC
        ';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'hotel_id' => $hotelId,
            'worker_id' => $workerId,
            'date' => $date,
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function listAll(): array
    {
        $sql = $this->incidentSelect() . '
            ORDER BY i.created_at DESC, i.id DESC
        ';

        return $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findStateId(int $stateId): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT 1 FROM statesincident WHERE id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $stateId]);

        return (bool) $stmt->fetchColumn();
    }

    public function findTypeId(int $typeId): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT 1 FROM typesincident WHERE id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $typeId]);

        return (bool) $stmt->fetchColumn();
    }

    public function findWorkerInHotel(int $workerId, int $hotelId): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT 1
             FROM workers
             WHERE id = :worker_id
               AND hotel_id = :hotel_id
             LIMIT 1'
        );
        $stmt->execute([
            'worker_id' => $workerId,
            'hotel_id' => $hotelId,
        ]);

        return (bool) $stmt->fetchColumn();
    }

    public function findRoomInHotel(int $roomId, int $hotelId): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT 1
             FROM rooms
             WHERE id = :room_id
               AND hotel_id = :hotel_id
             LIMIT 1'
        );
        $stmt->execute([
            'room_id' => $roomId,
            'hotel_id' => $hotelId,
        ]);

        return (bool) $stmt->fetchColumn();
    }


    public function findFloorHotelId(int $floorId): ?int
    {
        $stmt = $this->pdo->prepare(
            'SELECT hotel_id FROM floors WHERE id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $floorId]);

        $value = $stmt->fetchColumn();

        return $value !== false ? (int) $value : null;
    }



    public function deletePhotosByIncidentId(int $incidentId): void
    {
        $stmt = $this->pdo->prepare(
            'DELETE FROM photosincident WHERE incident_id = :incident_id'
        );
        $stmt->execute(['incident_id' => $incidentId]);
    }

    public function deleteLogsByIncidentId(int $incidentId): void
    {
        $stmt = $this->pdo->prepare(
            'DELETE FROM logstateincident WHERE incident_id = :incident_id'
        );
        $stmt->execute(['incident_id' => $incidentId]);
    }

    public function deleteIncident(int $incidentId): bool
    {
        $stmt = $this->pdo->prepare(
            'DELETE FROM incidents WHERE id = :id'
        );

        return $stmt->execute(['id' => $incidentId]);
    }

}
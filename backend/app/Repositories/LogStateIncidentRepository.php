<?php
/**
 * Accès aux historiques des incidents par chambre, hôtel et incident.
 */
namespace App\Repositories;

use PDO;

class LogStateIncidentRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * Historique des incidents d'un hôtel pour une journée.
     */
    public function findByHotelAndDate(int $hotelId, string $date): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT
                l.id AS log_id,
                l.action_type,
                l.old_state_id,
                l.new_state_id,
                i.id AS incident_id,
                r.room AS room_number,
                t.name AS type_incident,
                i.description,
                os.name AS old_state,
                ns.name AS new_state,
                CONCAT(w.firstname, \' \', w.lastname) AS worker_name,
                l.created_at
            FROM logstateincident l
            INNER JOIN incidents i
                ON i.id = l.incident_id
            INNER JOIN rooms r
                ON r.id = i.room_id
            LEFT JOIN statesincident os
                ON os.id = l.old_state_id
            LEFT JOIN statesincident ns
                ON ns.id = l.new_state_id
            LEFT JOIN typesincident t
                ON t.id = i.type_incident_id
            LEFT JOIN workers w
                ON w.id = l.worker_id
            WHERE r.hotel_id = :hotel_id
              AND l.created_at >= :date_start
              AND l.created_at < :date_end
            ORDER BY l.created_at ASC, l.id ASC'
        );

        $stmt->execute([
            'hotel_id' => $hotelId,
            'date_start' => $date . ' 00:00:00',
            'date_end' => date(
                'Y-m-d 00:00:00',
                strtotime($date . ' +1 day')
            ),
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Historique des incidents d'une chambre pour une journée.
     */
    public function findByRoomAndDate(int $roomId, string $date): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT
                l.id AS log_id,
                l.action_type,
                l.old_state_id,
                l.new_state_id,
                i.id AS incident_id,
                i.title,
                i.description,
                r.room AS room_number,
                t.name AS type_incident,
                os.name AS old_state,
                ns.name AS new_state,
                w.id AS worker_id,
                CONCAT(w.firstname, \' \', w.lastname) AS worker_name,
                l.created_at
            FROM logstateincident l
            INNER JOIN incidents i
                ON i.id = l.incident_id
            INNER JOIN rooms r
                ON r.id = i.room_id
            LEFT JOIN statesincident os
                ON os.id = l.old_state_id
            LEFT JOIN statesincident ns
                ON ns.id = l.new_state_id
            LEFT JOIN typesincident t
                ON t.id = i.type_incident_id
            LEFT JOIN workers w
                ON w.id = l.worker_id
            WHERE i.room_id = :room_id
              AND l.created_at >= :date_start
              AND l.created_at < :date_end
            ORDER BY l.created_at DESC, l.id ASC'
        );

        $stmt->execute([
            'room_id' => $roomId,
            'date_start' => $date . ' 00:00:00',
            'date_end' => date(
                'Y-m-d 00:00:00',
                strtotime($date . ' +1 day')
            ),
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Informations détaillées d'un incident pour son historique.
     */
    public function findIncidentDetails(int $incidentId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT
                i.id AS incident_id,
                i.title,
                i.description,
                i.created_at,
                i.state_id,
                s.name AS current_state,
                i.type_incident_id,
                t.name AS type_incident,
                i.room_id,
                r.room,
                h.name AS hotel_name,
                f.floor,
                b.name AS building_name
            FROM incidents i
            LEFT JOIN statesincident s
                ON s.id = i.state_id
            LEFT JOIN typesincident t
                ON t.id = i.type_incident_id
            LEFT JOIN rooms r
                ON r.id = i.room_id
            INNER JOIN floors f
                ON f.id = r.floor_id
            INNER JOIN buildings b
                ON b.id = f.building_id
            INNER JOIN hotels h
                ON h.id = r.hotel_id
            WHERE i.id = :incident_id
            LIMIT 1'
        );

        $stmt->execute(['incident_id' => $incidentId]);

        $incident = $stmt->fetch(PDO::FETCH_ASSOC);

        return $incident ?: null;
    }

    /**
     * Historique complet d'un incident.
     */
    public function findHistoryByIncident(int $incidentId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT
                l.id AS log_id,
                l.action_type,
                l.old_state_id,
                l.new_state_id,
                l.created_at,
                l.comment,
                old_s.name AS old_state_name,
                new_s.name AS new_state_name,
                w.id AS worker_id,
                w.firstname,
                w.lastname
            FROM logstateincident l
            LEFT JOIN statesincident old_s
                ON old_s.id = l.old_state_id
            LEFT JOIN statesincident new_s
                ON new_s.id = l.new_state_id
            LEFT JOIN workers w
                ON w.id = l.worker_id
            WHERE l.incident_id = :incident_id
            ORDER BY l.created_at DESC, l.id DESC'
        );

        $stmt->execute(['incident_id' => $incidentId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
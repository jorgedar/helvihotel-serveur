<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

class FloorRepository
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Retourne les étages d'un hôtel, regroupés par bâtiment.
     */
    public function findAllByHotel(int $hotelId): array
    {
        $sql = "
            SELECT
                f.floor,
                b.id AS building_id,
                b.name AS building_name
            FROM floors f
            INNER JOIN buildings b
                ON b.id = f.building_id
                AND b.hotel_id = f.hotel_id
            WHERE f.hotel_id = :hotel_id
            ORDER BY b.name ASC, f.floor ASC
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute(['hotel_id' => $hotelId]);

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $buildings = [];

        foreach ($rows as $row) {
            $buildingId = (int) $row['building_id'];

            if (!isset($buildings[$buildingId])) {
                $buildings[$buildingId] = [
                    'building_id' => $buildingId,
                    'building_name' => $row['building_name'],
                    'floors' => [],
                ];
            }

            $buildings[$buildingId]['floors'][] = $row['floor'];
        }

        return array_values($buildings);
    }

    /**
     * Retourne les étages d'un bâtiment.
     */
    public function findAllByBuilding(int $buildingId): array
    {
        $sql = "
            SELECT
                f.id AS floor_id,
                f.floor,
                b.id AS building_id,
                b.name AS building_name,
                h.id AS hotel_id,
                h.name AS hotel_name
            FROM floors f
            INNER JOIN buildings b
                ON b.id = f.building_id
                AND b.hotel_id = f.hotel_id
            INNER JOIN hotels h
                ON h.id = f.hotel_id
            WHERE b.id = :building_id
            ORDER BY f.floor ASC
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute(['building_id' => $buildingId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Retourne le détail d'un étage et les chambres qui lui sont rattachées.
     */
    public function findDetails(int $floorId): ?array
    {
        $sql = "
            SELECT
                f.id AS floor_id,
                f.floor,
                f.hotel_id,
                h.name AS hotel_name,
                h.address,
                h.city,
                h.country,
                b.name AS building_name,
                r.id AS room_id,
                r.room
            FROM floors f
            INNER JOIN hotels h
                ON h.id = f.hotel_id
            INNER JOIN buildings b
                ON b.id = f.building_id
                AND b.hotel_id = f.hotel_id
            LEFT JOIN rooms r
                ON r.floor_id = f.id
                AND r.hotel_id = f.hotel_id
                AND r.building_id = f.building_id
            WHERE f.id = :floor_id
            ORDER BY r.room ASC
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute(['floor_id' => $floorId]);

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (!$rows) {
            return null;
        }

        $first = $rows[0];

        $floor = [
            'floor_id' => (int) $first['floor_id'],
            'floor' => $first['floor'],
            'hotel_id' => (int) $first['hotel_id'],
            'hotel_name' => $first['hotel_name'],
            'address' => $first['address'],
            'city' => $first['city'],
            'country' => $first['country'],
            'building_name' => $first['building_name'],
            'rooms' => [],
        ];

        foreach ($rows as $row) {
            if ($row['room_id'] !== null) {
                $floor['rooms'][] = [
                    'room_id' => (int) $row['room_id'],
                    'room' => $row['room'],
                ];
            }
        }

        return $floor;
    }

    /**
     * Crée un étage.
     */
    public function create(
        string $floor,
        int $hotelId,
        int $buildingId
    ): int {
        $sql = "
            INSERT INTO floors (floor, hotel_id, building_id)
            VALUES (:floor, :hotel_id, :building_id)
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'floor' => $floor,
            'hotel_id' => $hotelId,
            'building_id' => $buildingId,
        ]);

        return (int) $this->db->lastInsertId();
    }

    /**
     * Modifie uniquement le libellé de l'étage.
     */
    public function update(int $floorId, string $floor): bool
    {
        $sql = "
            UPDATE floors
            SET floor = :floor
            WHERE id = :id
        ";

        $stmt = $this->db->prepare($sql);

        return $stmt->execute([
            'floor' => $floor,
            'id' => $floorId,
        ]);
    }

    /**
     * Supprime un étage.
     */
    public function delete(int $floorId): bool
    {
        $stmt = $this->db->prepare("
            DELETE FROM floors
            WHERE id = :id
        ");

        $stmt->execute(['id' => $floorId]);

        return $stmt->rowCount() > 0;
    }

    /**
     * Vérifie qu'un bâtiment appartient bien à l'hôtel indiqué.
     */
    public function buildingBelongsToHotel(
        int $buildingId,
        int $hotelId
    ): bool {
        $stmt = $this->db->prepare("
            SELECT 1
            FROM buildings
            WHERE id = :building_id
              AND hotel_id = :hotel_id
            LIMIT 1
        ");

        $stmt->execute([
            'building_id' => $buildingId,
            'hotel_id' => $hotelId,
        ]);

        return (bool) $stmt->fetchColumn();
    }

    /**
     * Récupère l'hôtel auquel appartient un étage.
     */
    public function findHotelIdByFloor(int $floorId): ?int
    {
        $stmt = $this->db->prepare("
            SELECT hotel_id
            FROM floors
            WHERE id = :id
            LIMIT 1
        ");

        $stmt->execute(['id' => $floorId]);

        $hotelId = $stmt->fetchColumn();

        return $hotelId !== false ? (int) $hotelId : null;
    }

    /**
     * Récupère l'hôtel auquel appartient un bâtiment.
     */
    public function findHotelIdByBuilding(int $buildingId): ?int
    {
        $stmt = $this->db->prepare("
            SELECT hotel_id
            FROM buildings
            WHERE id = :id
            LIMIT 1
        ");

        $stmt->execute(['id' => $buildingId]);

        $hotelId = $stmt->fetchColumn();

        return $hotelId !== false ? (int) $hotelId : null;
    }

    /**
     * Vérifie l'existence d'un étage.
     */
    public function exists(int $floorId): bool
    {
        $stmt = $this->db->prepare("
            SELECT 1
            FROM floors
            WHERE id = :id
            LIMIT 1
        ");

        $stmt->execute(['id' => $floorId]);

        return (bool) $stmt->fetchColumn();
    }
}
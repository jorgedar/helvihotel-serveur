<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

final class BuildingRepository
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::getConnection();
    }

    public function findAllByCompany(int $companyId): array
    {
        $sql = "
            SELECT
                b.id AS building_id,
                b.name AS building_name,
                h.name AS hotel_name
            FROM buildings b
            INNER JOIN hotels h ON h.id = b.hotel_id
            WHERE h.company_id = :company_id
            ORDER BY h.name ASC, b.name ASC
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['company_id' => $companyId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findAllByHotel(int $hotelId): array
    {
        $sql = "
            SELECT
                b.id AS building_id,
                b.name AS building_name,
                h.name AS hotel_name
            FROM buildings b
            INNER JOIN hotels h ON h.id = b.hotel_id
            WHERE b.hotel_id = :hotel_id
            ORDER BY b.name ASC
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['hotel_id' => $hotelId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findHotelIdByBuilding(int $buildingId): ?int
    {
        $sql = "
            SELECT hotel_id
            FROM buildings
            WHERE id = :building_id
            LIMIT 1
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['building_id' => $buildingId]);

        $hotelId = $stmt->fetchColumn();

        return $hotelId !== false ? (int) $hotelId : null;
    }

    public function findDetails(int $buildingId): ?array
    {
        $sql = "
            SELECT
                b.id AS building_id,
                b.name AS building_name,
                h.id AS hotel_id,
                h.name AS hotel_name,
                h.address,
                h.city,
                h.country,
                h.email,
                h.phone,
                f.id AS floor_id,
                f.floor,
                r.id AS room_id,
                r.room,
                r.capacity,
                r.description,
                sr.name AS state_name,
                tr.name AS type_name
            FROM buildings b
            INNER JOIN hotels h ON h.id = b.hotel_id
            LEFT JOIN floors f ON f.building_id = b.id
            LEFT JOIN rooms r ON r.floor_id = f.id
            LEFT JOIN statesroom sr ON sr.id = r.state_room_id
            LEFT JOIN typesroom tr ON tr.id = r.type_room_id
            WHERE b.id = :building_id
            ORDER BY f.floor ASC, r.room ASC
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['building_id' => $buildingId]);

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (!$rows) {
            return null;
        }

        $building = [
            'building_id' => (int) $rows[0]['building_id'],
            'building_name' => $rows[0]['building_name'],
            'hotel_id' => (int) $rows[0]['hotel_id'],
            'hotel_name' => $rows[0]['hotel_name'],
            'address' => $rows[0]['address'],
            'city' => $rows[0]['city'],
            'country' => $rows[0]['country'],
            'email' => $rows[0]['email'],
            'phone' => $rows[0]['phone'],
            'floors' => []
        ];

        $floorIndexes = [];

        foreach ($rows as $row) {
            if ($row['floor_id'] === null) {
                continue;
            }

            $floorId = (int) $row['floor_id'];

            if (!isset($floorIndexes[$floorId])) {
                $floorIndexes[$floorId] = count($building['floors']);

                $building['floors'][] = [
                    'floor_id' => $floorId,
                    'floor' => $row['floor'],
                    'rooms' => []
                ];
            }

            if ($row['room_id'] !== null) {
                $floorIndex = $floorIndexes[$floorId];

                $building['floors'][$floorIndex]['rooms'][] = [
                    'room_id' => (int) $row['room_id'],
                    'room' => $row['room'],
                    'capacity' => $row['capacity'],
                    'description' => $row['description'],
                    'state_name' => $row['state_name'],
                    'type_name' => $row['type_name']
                ];
            }
        }

        return $building;
    }

    public function nameExists(
        int $hotelId,
        string $name,
        ?int $excludeBuildingId = null
    ): bool {
        $sql = "
            SELECT 1
            FROM buildings
            WHERE hotel_id = :hotel_id
              AND name = :name
        ";

        $params = [
            'hotel_id' => $hotelId,
            'name' => $name
        ];

        if ($excludeBuildingId !== null) {
            $sql .= " AND id <> :building_id";
            $params['building_id'] = $excludeBuildingId;
        }

        $sql .= " LIMIT 1";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchColumn() !== false;
    }

    public function create(string $name, int $hotelId): int
    {
        $sql = "
            INSERT INTO buildings (name, hotel_id)
            VALUES (:name, :hotel_id)
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'name' => $name,
            'hotel_id' => $hotelId
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $buildingId, string $name): void
    {
        $sql = "
            UPDATE buildings
            SET name = :name
            WHERE id = :building_id
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'name' => $name,
            'building_id' => $buildingId
        ]);
    }

    public function delete(int $buildingId): bool
    {
        $sql = "
            DELETE FROM buildings
            WHERE id = :building_id
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['building_id' => $buildingId]);

        return $stmt->rowCount() > 0;
    }
}
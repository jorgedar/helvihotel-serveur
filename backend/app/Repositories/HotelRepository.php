<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - HOTEL REPOSITORY
|--------------------------------------------------------------------------
| Centralise les requêtes SQL liées aux hôtels et à leur structure.
*/

final class HotelRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Récupère un hôtel avec le nom de son entreprise.
     */
    public function findById(int $hotelId): ?array
    {
        $sql = "
            SELECT
                h.id,
                h.name,
                h.address,
                h.zipcode,
                h.city,
                h.country,
                h.email,
                h.phone,
                h.created_at,
                h.company_id,
                c.name AS company_name
            FROM hotels h
            INNER JOIN companies c ON c.id = h.company_id
            WHERE h.id = :hotel_id
            LIMIT 1
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['hotel_id' => $hotelId]);

        $hotel = $stmt->fetch(PDO::FETCH_ASSOC);

        return $hotel ?: null;
    }

    /**
     * Récupère tous les hôtels d'une entreprise.
     */
    public function findByCompanyId(int $companyId): array
    {
        $sql = "
            SELECT
                id,
                name,
                address,
                zipcode,
                city,
                country,
                email,
                phone,
                created_at,
                company_id
            FROM hotels
            WHERE company_id = :company_id
            ORDER BY created_at DESC, id DESC
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['company_id' => $companyId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Récupère un hôtel avec ses bâtiments, étages et chambres.
     */
    public function findDetailsById(int $hotelId): ?array
    {
        $hotel = $this->findById($hotelId);

        if ($hotel === null) {
            return null;
        }

        // Bâtiments de l'hôtel.
        $stmt = $this->pdo->prepare("
            SELECT
                id,
                name,
                hotel_id
            FROM buildings
            WHERE hotel_id = :hotel_id
            ORDER BY name ASC, id ASC
        ");

        $stmt->execute(['hotel_id' => $hotelId]);

        $buildings = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Indexation des bâtiments pour construire la hiérarchie.
        $buildingIndexes = [];

        foreach ($buildings as $index => $building) {
            $buildings[$index]['floors'] = [];
            $buildingIndexes[(int) $building['id']] = $index;
        }

        // Étages de l'hôtel.
        $stmt = $this->pdo->prepare("
            SELECT
                id,
                floor,
                hotel_id,
                building_id
            FROM floors
            WHERE hotel_id = :hotel_id
            ORDER BY building_id ASC, id ASC
        ");

        $stmt->execute(['hotel_id' => $hotelId]);

        $floors = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $floorIndexes = [];

        foreach ($floors as $floor) {
            $buildingId = (int) $floor['building_id'];

            if (!isset($buildingIndexes[$buildingId])) {
                continue;
            }

            $floor['rooms'] = [];

            $buildingIndex = $buildingIndexes[$buildingId];

            $buildings[$buildingIndex]['floors'][] = $floor;

            $floorIndex = count(
                $buildings[$buildingIndex]['floors']
            ) - 1;

            $floorIndexes[(int) $floor['id']] = [
                'building_index' => $buildingIndex,
                'floor_index' => $floorIndex,
            ];
        }

        // Chambres avec leur type et leur état.
        $stmt = $this->pdo->prepare("
            SELECT
                r.id,
                r.room,
                r.capacity,
                r.description,
                r.created_at,
                r.floor_id,
                r.hotel_id,
                r.building_id,
                r.state_room_id,
                sr.name AS state_name,
                r.type_room_id,
                tr.name AS type_name
            FROM rooms r
            INNER JOIN statesroom sr
                ON sr.id = r.state_room_id
            INNER JOIN typesroom tr
                ON tr.id = r.type_room_id
            WHERE r.hotel_id = :hotel_id
            ORDER BY r.building_id ASC, r.floor_id ASC, r.room ASC, r.id ASC
        ");

        $stmt->execute(['hotel_id' => $hotelId]);

        $rooms = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rooms as $room) {
            $floorId = (int) $room['floor_id'];

            if (!isset($floorIndexes[$floorId])) {
                continue;
            }

            $buildingIndex = $floorIndexes[$floorId]['building_index'];
            $floorIndex = $floorIndexes[$floorId]['floor_index'];

            $buildings[$buildingIndex]['floors'][$floorIndex]['rooms'][] = $room;
        }

        $hotel['buildings'] = $buildings;

        return $hotel;
    }

    /**
     * Crée un hôtel dans une entreprise.
     */
    public function create(array $data): int
    {
        $sql = "
            INSERT INTO hotels (
                name,
                address,
                zipcode,
                city,
                country,
                email,
                phone,
                company_id
            ) VALUES (
                :name,
                :address,
                :zipcode,
                :city,
                :country,
                :email,
                :phone,
                :company_id
            )
        ";

        $stmt = $this->pdo->prepare($sql);

        $stmt->execute([
            'name'       => $data['name'],
            'address'    => $data['address'],
            'zipcode'    => $data['zipcode'],
            'city'       => $data['city'],
            'country'    => $data['country'],
            'email'      => $data['email'] ?? null,
            'phone'      => $data['phone'] ?? null,
            'company_id' => $data['company_id'],
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Modifie uniquement les champs transmis.
     */
    public function updateById(int $hotelId, array $data): bool
    {
        if (empty($data)) {
            return false;
        }

        $allowedFields = [
            'name',
            'address',
            'zipcode',
            'city',
            'country',
            'email',
            'phone',
        ];

        $setParts = [];
        $params = ['hotel_id' => $hotelId];

        foreach ($data as $field => $value) {
            if (!in_array($field, $allowedFields, true)) {
                continue;
            }

            $setParts[] = "{$field} = :{$field}";
            $params[$field] = $value;
        }

        if (empty($setParts)) {
            return false;
        }

        $sql = "
            UPDATE hotels
            SET " . implode(', ', $setParts) . "
            WHERE id = :hotel_id
        ";

        $stmt = $this->pdo->prepare($sql);

        return $stmt->execute($params);
    }

    /**
     * Vérifie si des employés sont rattachés à un hôtel.
     */
    public function hasWorkers(int $hotelId): bool
    {
        $stmt = $this->pdo->prepare("
            SELECT 1
            FROM workers
            WHERE hotel_id = :hotel_id
            LIMIT 1
        ");

        $stmt->execute(['hotel_id' => $hotelId]);

        return (bool) $stmt->fetchColumn();
    }

    /**
     * Vérifie si un hôtel possède encore des bâtiments.
     */
    public function hasBuildings(int $hotelId): bool
    {
        $stmt = $this->pdo->prepare("
            SELECT 1
            FROM buildings
            WHERE hotel_id = :hotel_id
            LIMIT 1
        ");

        $stmt->execute(['hotel_id' => $hotelId]);

        return (bool) $stmt->fetchColumn();
    }

    /**
     * Supprime un hôtel.
     */
    public function deleteById(int $hotelId): bool
    {
        $stmt = $this->pdo->prepare("
            DELETE FROM hotels
            WHERE id = :hotel_id
        ");

        $stmt->execute(['hotel_id' => $hotelId]);

        return $stmt->rowCount() > 0;
    }
}
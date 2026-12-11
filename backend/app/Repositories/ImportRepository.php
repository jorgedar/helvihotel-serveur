<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;
use PDOException;
use RuntimeException;

/**
 * Centralise les accès SQL aux profils et aux données d'import hôtelier.
 */
class ImportRepository
{
    private PDO $db;

    /** @var array<string, array<string, bool>> */
    private array $columnsCache = [];

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    public function getConnection(): PDO
    {
        return $this->db;
    }

    /* =========================================================
       PROFILS D'IMPORT
    ========================================================= */

    public function listHotelImportProfiles(int $hotelId): array
    {
        $sql = "
            SELECT
                id,
                hotel_id,
                name,
                file_type,
                delimiter,
                date_format,
                config_json
            FROM hotel_import_profiles
            WHERE hotel_id = :hotel_id
            ORDER BY name ASC, id ASC
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute(['hotel_id' => $hotelId]);

        $profiles = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($profiles as &$profile) {
            $config = json_decode(
                (string) ($profile['config_json'] ?? '{}'),
                true
            );

            $profile['config'] = is_array($config) ? $config : [];

            unset($profile['config_json']);
        }

        return $profiles;
    }

    public function findHotelImportProfile(
        int $profileId,
        int $hotelId
    ): ?array {
        $sql = "
            SELECT
                id,
                hotel_id,
                name,
                file_type,
                delimiter,
                date_format,
                config_json
            FROM hotel_import_profiles
            WHERE id = :id
              AND hotel_id = :hotel_id
            LIMIT 1
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'id' => $profileId,
            'hotel_id' => $hotelId,
        ]);

        $profile = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$profile) {
            return null;
        }

        $config = json_decode(
            (string) ($profile['config_json'] ?? '{}'),
            true
        );

        $profile['config'] = is_array($config) ? $config : [];

        unset($profile['config_json']);

        return $profile;
    }

    public function saveHotelImportProfile(
        array $data,
        int $hotelId
    ): int {
        $configJson = json_encode(
            $data['config'] ?? [],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );

        if ($configJson === false) {
            throw new RuntimeException(
                'Impossible de convertir la configuration du profil.'
            );
        }

        $profileId = isset($data['id']) && (int) $data['id'] > 0
            ? (int) $data['id']
            : null;

        if ($profileId !== null) {
            $sql = "
                UPDATE hotel_import_profiles
                SET
                    name = :name,
                    file_type = :file_type,
                    delimiter = :delimiter,
                    date_format = :date_format,
                    config_json = :config_json
                WHERE id = :id
                  AND hotel_id = :hotel_id
            ";

            $stmt = $this->db->prepare($sql);
            $stmt->execute([
                'name' => $data['name'],
                'file_type' => $data['file_type'],
                'delimiter' => $data['delimiter'] ?? ',',
                'date_format' => $data['date_format'] ?? 'Y-m-d',
                'config_json' => $configJson,
                'id' => $profileId,
                'hotel_id' => $hotelId,
            ]);

            if ($stmt->rowCount() === 0) {
                // Distingue un profil existant inchangé d'un profil inexistant.
                $existing = $this->findHotelImportProfile(
                    $profileId,
                    $hotelId
                );

                if ($existing === null) {
                    throw new RuntimeException(
                        'Profil d’import introuvable pour cet hôtel.'
                    );
                }
            }

            return $profileId;
        }

        $sql = "
            INSERT INTO hotel_import_profiles (
                hotel_id,
                name,
                file_type,
                delimiter,
                date_format,
                config_json
            ) VALUES (
                :hotel_id,
                :name,
                :file_type,
                :delimiter,
                :date_format,
                :config_json
            )
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'hotel_id' => $hotelId,
            'name' => $data['name'],
            'file_type' => $data['file_type'],
            'delimiter' => $data['delimiter'] ?? ',',
            'date_format' => $data['date_format'] ?? 'Y-m-d',
            'config_json' => $configJson,
        ]);

        return (int) $this->db->lastInsertId();
    }

    /* =========================================================
       CHAMBRES
    ========================================================= */

    public function getHotelRooms(int $hotelId): array
    {
        $sql = "
            SELECT
                id AS room_id,
                room,
                floor_id,
                building_id,
                hotel_id
            FROM rooms
            WHERE hotel_id = :hotel_id
            ORDER BY building_id ASC, floor_id ASC, room ASC
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute(['hotel_id' => $hotelId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getHotelRoomIds(int $hotelId): array
    {
        $stmt = $this->db->prepare("
            SELECT id
            FROM rooms
            WHERE hotel_id = :hotel_id
        ");

        $stmt->execute(['hotel_id' => $hotelId]);

        return array_map(
            'intval',
            $stmt->fetchAll(PDO::FETCH_COLUMN)
        );
    }

    public function getRoomStateId(int $roomId, int $hotelId): ?int
    {
        $stmt = $this->db->prepare("
            SELECT state_room_id
            FROM rooms
            WHERE id = :room_id
              AND hotel_id = :hotel_id
            LIMIT 1
        ");

        $stmt->execute([
            'room_id' => $roomId,
            'hotel_id' => $hotelId,
        ]);

        $value = $stmt->fetchColumn();

        return $value === false || $value === null
            ? null
            : (int) $value;
    }

    public function updateRoomState(
        int $roomId,
        int $hotelId,
        int $stateId
    ): bool {
        $stmt = $this->db->prepare("
            UPDATE rooms
            SET state_room_id = :state_id
            WHERE id = :room_id
              AND hotel_id = :hotel_id
        ");

        $stmt->execute([
            'state_id' => $stateId,
            'room_id' => $roomId,
            'hotel_id' => $hotelId,
        ]);

        return $stmt->rowCount() > 0;
    }

    /* =========================================================
       ÉTATS DES CHAMBRES
    ========================================================= */

    public function getRoomStates(): array
    {
        $stmt = $this->db->query("
            SELECT id, name
            FROM statesroom
            ORDER BY id ASC
        ");

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /* =========================================================
       HISTORIQUE DES ÉTATS
    ========================================================= */

    public function getRoomsTouchedToday(int $hotelId): array
    {
        $sql = "
            SELECT DISTINCT l.room_id
            FROM logstateroom l
            INNER JOIN rooms r
                ON r.id = l.room_id
            WHERE r.hotel_id = :hotel_id
              AND DATE(l.timestamp) = CURDATE()
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute(['hotel_id' => $hotelId]);

        return array_map(
            'intval',
            $stmt->fetchAll(PDO::FETCH_COLUMN)
        );
    }

    /* =========================================================
       STATUT MÉTIER DES CHAMBRES
    ========================================================= */

    public function upsertRoomBusinessStatus(
        int $hotelId,
        array $row
    ): void {
        $roomId = (int) $row['room_id'];

        $values = [
            'has_checkout_today' => (int) ($row['has_checkout_today'] ?? 0),
            'has_arrival_today' => (int) ($row['has_arrival_today'] ?? 0),
            'has_arrival_tomorrow' => (int) ($row['has_arrival_tomorrow'] ?? 0),
            'is_stayover' => (int) ($row['is_stayover'] ?? 0),
            'occupancy_status' => $row['occupancy_status'] ?? 'vacant',
        ];

        $columns = $this->getTableColumns('room_business_status');

        $hasLastImportedAt = isset($columns['last_imported_at']);

        $select = $this->db->prepare("
            SELECT id
            FROM room_business_status
            WHERE hotel_id = :hotel_id
              AND room_id = :room_id
            LIMIT 1
        ");

        $select->execute([
            'hotel_id' => $hotelId,
            'room_id' => $roomId,
        ]);

        $existingId = $select->fetchColumn();

        if ($existingId !== false) {
            $sql = "
                UPDATE room_business_status
                SET
                    has_checkout_today = :checkout,
                    has_arrival_today = :arrival,
                    has_arrival_tomorrow = :arrival_tomorrow,
                    is_stayover = :stayover,
                    occupancy_status = :occupancy
            ";

            if ($hasLastImportedAt) {
                $sql .= ", last_imported_at = NOW()";
            }

            $sql .= "
                WHERE id = :id
                  AND hotel_id = :hotel_id
                  AND room_id = :room_id
            ";

            $stmt = $this->db->prepare($sql);
            $stmt->execute([
                'checkout' => $values['has_checkout_today'],
                'arrival' => $values['has_arrival_today'],
                'arrival_tomorrow' => $values['has_arrival_tomorrow'],
                'stayover' => $values['is_stayover'],
                'occupancy' => $values['occupancy_status'],
                'id' => (int) $existingId,
                'hotel_id' => $hotelId,
                'room_id' => $roomId,
            ]);

            return;
        }

        $columnsSql = "
            hotel_id,
            room_id,
            has_checkout_today,
            has_arrival_today,
            has_arrival_tomorrow,
            is_stayover,
            occupancy_status
        ";

        $valuesSql = "
            :hotel_id,
            :room_id,
            :checkout,
            :arrival,
            :arrival_tomorrow,
            :stayover,
            :occupancy
        ";

        if ($hasLastImportedAt) {
            $columnsSql .= ', last_imported_at';
            $valuesSql .= ', NOW()';
        }

        $sql = "
            INSERT INTO room_business_status (
                {$columnsSql}
            ) VALUES (
                {$valuesSql}
            )
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'hotel_id' => $hotelId,
            'room_id' => $roomId,
            'checkout' => $values['has_checkout_today'],
            'arrival' => $values['has_arrival_today'],
            'arrival_tomorrow' => $values['has_arrival_tomorrow'],
            'stayover' => $values['is_stayover'],
            'occupancy' => $values['occupancy_status'],
        ]);
    }

    /* =========================================================
       RÉSERVATIONS IMPORTÉES
    ========================================================= */

    public function reservationImportsTableExists(): bool
    {
        $stmt = $this->db->prepare("
            SELECT COUNT(*)
            FROM information_schema.tables
            WHERE table_schema = DATABASE()
              AND table_name = 'room_reservation_imports'
        ");

        $stmt->execute();

        return (int) $stmt->fetchColumn() > 0;
    }

    public function loadHotelReservationSnapshot(int $hotelId): array
    {
        if (!$this->reservationImportsTableExists()) {
            return [];
        }

        $stmt = $this->db->prepare("
            SELECT
                id,
                hotel_id,
                room_id,
                room_number_raw,
                reservation_external_id,
                start_date,
                end_date,
                profile_id,
                imported_at
            FROM room_reservation_imports
            WHERE hotel_id = :hotel_id
            ORDER BY room_id ASC, start_date ASC, end_date ASC
        ");

        $stmt->execute(['hotel_id' => $hotelId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function upsertReservationImportRow(
        int $hotelId,
        array $row
    ): int {
        $reservationId = isset($row['id']) && (int) $row['id'] > 0
            ? (int) $row['id']
            : null;

        $values = [
            'hotel_id' => $hotelId,
            'room_id' => (int) $row['room_id'],
            'room_number_raw' => $row['room_number_raw'] ?? null,
            'reservation_external_id' => $row['reservation_external_id'] ?? null,
            'start_date' => $row['start_date'],
            'end_date' => $row['end_date'],
            'profile_id' => !empty($row['profile_id'])
                ? (int) $row['profile_id']
                : null,
        ];

        if ($reservationId !== null) {
            $sql = "
                UPDATE room_reservation_imports
                SET
                    room_id = :room_id,
                    room_number_raw = :room_number_raw,
                    reservation_external_id = :external_id,
                    start_date = :start_date,
                    end_date = :end_date,
                    profile_id = :profile_id,
                    imported_at = NOW()
                WHERE id = :id
                  AND hotel_id = :hotel_id
            ";

            $stmt = $this->db->prepare($sql);
            $stmt->execute([
                'room_id' => $values['room_id'],
                'room_number_raw' => $values['room_number_raw'],
                'external_id' => $values['reservation_external_id'],
                'start_date' => $values['start_date'],
                'end_date' => $values['end_date'],
                'profile_id' => $values['profile_id'],
                'id' => $reservationId,
                'hotel_id' => $hotelId,
            ]);

            if ($stmt->rowCount() > 0) {
                return $reservationId;
            }

            // Vérifie qu'une ligne inchangée existe toujours dans cet hôtel.
            $check = $this->db->prepare("
                SELECT id
                FROM room_reservation_imports
                WHERE id = :id
                  AND hotel_id = :hotel_id
                LIMIT 1
            ");

            $check->execute([
                'id' => $reservationId,
                'hotel_id' => $hotelId,
            ]);

            $existingId = $check->fetchColumn();

            if ($existingId !== false) {
                return (int) $existingId;
            }
        }

        $sql = "
            INSERT INTO room_reservation_imports (
                hotel_id,
                room_id,
                room_number_raw,
                reservation_external_id,
                start_date,
                end_date,
                profile_id,
                imported_at
            ) VALUES (
                :hotel_id,
                :room_id,
                :room_number_raw,
                :external_id,
                :start_date,
                :end_date,
                :profile_id,
                NOW()
            )
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'hotel_id' => $values['hotel_id'],
            'room_id' => $values['room_id'],
            'room_number_raw' => $values['room_number_raw'],
            'external_id' => $values['reservation_external_id'],
            'start_date' => $values['start_date'],
            'end_date' => $values['end_date'],
            'profile_id' => $values['profile_id'],
        ]);

        return (int) $this->db->lastInsertId();
    }

    /* =========================================================
       OUTILS SQL
    ========================================================= */

    private function getTableColumns(string $tableName): array
    {
        // Les noms de tables ne sont pas des paramètres PDO :
        // seuls les noms explicitement autorisés sont acceptés.
        $allowedTables = [
            'room_business_status',
            'room_reservation_imports',
            'hotel_import_profiles',
            'rooms',
            'statesroom',
            'logstateroom',
        ];

        if (!in_array($tableName, $allowedTables, true)) {
            throw new RuntimeException(
                'Nom de table non autorisé.'
            );
        }

        if (isset($this->columnsCache[$tableName])) {
            return $this->columnsCache[$tableName];
        }

        $stmt = $this->db->query(
            "SHOW COLUMNS FROM `{$tableName}`"
        );

        $columns = [];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $column) {
            $columns[$column['Field']] = true;
        }

        $this->columnsCache[$tableName] = $columns;

        return $columns;
    }
}
<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;
use PDOException;
use RuntimeException;

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - WORKER REPOSITORY
|--------------------------------------------------------------------------
| Centralise les requêtes SQL liées aux employés.
| Les données sont systématiquement limitées à l'entreprise concernée.
*/

final class WorkerRepository
{
    private PDO $connection;

    /**
     * Initialise le repository avec la connexion PDO de l'application.
     */
    public function __construct()
    {
        $this->connection = Database::getConnection();
    }

    /**
     * Retourne tous les employés d'une entreprise.
     */
    public function findAllByCompany(int $companyId): array
    {
        $sql = "
            SELECT
                w.id AS worker_id,
                w.lastname,
                w.firstname,
                w.phone,
                w.email,
                w.is_active,
                w.created_at,
                w.company_id,
                u.id AS user_id,
                u.username,
                tw.id AS typeworker_id,
                tw.name AS typeworker_name,
                h.id AS hotel_id,
                h.name AS hotel_name,
                h.city
            FROM workers w
            LEFT JOIN users u ON u.id = w.user_id
            INNER JOIN typesworker tw ON tw.id = w.type_worker_id
            LEFT JOIN hotels h ON h.id = w.hotel_id
            WHERE w.company_id = :company_id
            ORDER BY h.id, w.id DESC
        ";

        $statement = $this->connection->prepare($sql);
        $statement->execute([
            'company_id' => $companyId,
        ]);

        return $statement->fetchAll();
    }

    /**
     * Retourne les employés d'un hôtel regroupés par type de personnel.
     */
    public function findAllByHotel(int $hotelId, int $companyId): array
    {
        $sql = "
            SELECT
                w.id AS worker_id,
                w.lastname,
                w.firstname,
                w.phone,
                w.email,
                w.is_active,
                w.created_at,
                w.company_id,
                u.id AS user_id,
                u.username,
                tw.id AS typeworker_id,
                tw.name AS typeworker_name,
                h.id AS hotel_id,
                h.name AS hotel_name,
                h.city,
                c.id AS company_id,
                c.name AS company_name
            FROM workers w
            INNER JOIN users u ON u.id = w.user_id
            INNER JOIN typesworker tw ON tw.id = w.type_worker_id
            INNER JOIN hotels h ON h.id = w.hotel_id
            INNER JOIN companies c ON c.id = w.company_id
            WHERE w.hotel_id = :hotel_id
              AND w.company_id = :company_id
            ORDER BY
                tw.id ASC,
                tw.name ASC,
                w.lastname ASC,
                w.firstname ASC
        ";

        $statement = $this->connection->prepare($sql);
        $statement->execute([
            'hotel_id' => $hotelId,
            'company_id' => $companyId,
        ]);

        $rows = $statement->fetchAll();

        $grouped = [];

        foreach ($rows as $worker) {
            $typeName = $worker['typeworker_name'];

            if (!isset($grouped[$typeName])) {
                $grouped[$typeName] = [
                    'typeworker_id' => $worker['typeworker_id'],
                    'typeworker_name' => $typeName,
                    'workers' => [],
                ];
            }

            $grouped[$typeName]['workers'][] = $worker;
        }

        return array_values($grouped);
    }

    /**
     * Retourne les employés d'une entreprise organisés par hôtel.
     */
    public function findAllGroupedByCompany(int $companyId): ?array
    {
        $sql = "
            SELECT
                c.id AS company_id,
                c.name AS company_name,
                h.id AS hotel_id,
                h.name AS hotel_name,
                w.id AS worker_id,
                w.lastname,
                w.firstname
            FROM companies c
            LEFT JOIN hotels h ON h.company_id = c.id
            LEFT JOIN workers w
                ON w.hotel_id = h.id
                AND w.company_id = c.id
            WHERE c.id = :company_id
            ORDER BY h.id, w.lastname, w.firstname
        ";

        $statement = $this->connection->prepare($sql);
        $statement->execute([
            'company_id' => $companyId,
        ]);

        $rows = $statement->fetchAll();

        if ($rows === []) {
            return null;
        }

        $result = [
            'company' => [
                'id' => $rows[0]['company_id'],
                'name' => $rows[0]['company_name'],
            ],
            'hotels' => [],
            'workers_without_hotel' => [],
        ];

        foreach ($rows as $row) {
            if ($row['hotel_id'] === null) {
                continue;
            }

            $hotelId = (int) $row['hotel_id'];

            if (!isset($result['hotels'][$hotelId])) {
                $result['hotels'][$hotelId] = [
                    'id' => $hotelId,
                    'name' => $row['hotel_name'],
                    'workers' => [],
                ];
            }

            if ($row['worker_id'] !== null) {
                $result['hotels'][$hotelId]['workers'][] = [
                    'id' => $row['worker_id'],
                    'lastname' => $row['lastname'],
                    'firstname' => $row['firstname'],
                ];
            }
        }

        $result['hotels'] = array_values($result['hotels']);

        // Inclut les employés Admin qui ne sont affectés à aucun hôtel.
        $sqlUnassigned = "
            SELECT id, lastname, firstname
            FROM workers
            WHERE company_id = :company_id
              AND hotel_id IS NULL
            ORDER BY lastname, firstname
        ";

        $statementUnassigned = $this->connection->prepare($sqlUnassigned);
        $statementUnassigned->execute([
            'company_id' => $companyId,
        ]);

        $result['workers_without_hotel'] =
            $statementUnassigned->fetchAll();

        return $result;
    }

    /**
     * Retourne les employés de tous les hôtels d'une entreprise.
     */
    public function findAllByCompanyGroupedByHotel(int $companyId): array
    {
        $sql = "
            SELECT
                h.id AS hotel_id,
                h.name AS hotel_name,
                h.address,
                h.zipcode,
                h.city,
                h.country,
                h.company_id,
                w.id AS worker_id,
                w.firstname,
                w.lastname
            FROM hotels h
            LEFT JOIN workers w
                ON w.hotel_id = h.id
                AND w.company_id = h.company_id
            WHERE h.company_id = :company_id
            ORDER BY h.id, w.lastname, w.firstname
        ";

        $statement = $this->connection->prepare($sql);
        $statement->execute([
            'company_id' => $companyId,
        ]);

        $rows = $statement->fetchAll();
        $result = [];

        foreach ($rows as $row) {
            $hotelId = (int) $row['hotel_id'];

            if (!isset($result[$hotelId])) {
                $result[$hotelId] = [
                    'hotel' => [
                        'id' => $row['hotel_id'],
                        'name' => $row['hotel_name'],
                        'address' => $row['address'],
                        'zipcode' => $row['zipcode'],
                        'city' => $row['city'],
                        'country' => $row['country'],
                        'company_id' => $row['company_id'],
                    ],
                    'workers' => [],
                ];
            }

            if ($row['worker_id'] !== null) {
                $result[$hotelId]['workers'][] = [
                    'id' => $row['worker_id'],
                    'firstname' => $row['firstname'],
                    'lastname' => $row['lastname'],
                ];
            }
        }

        return array_values($result);
    }

    /**
     * Recherche un employé dans une entreprise.
     */
    public function findById(int $workerId, int $companyId): ?array
    {
        $sql = "
            SELECT
                w.id AS worker_id,
                w.lastname,
                w.firstname,
                w.phone,
                w.email,
                w.is_active,
                w.created_at,
                w.company_id,
                u.id AS user_id,
                u.username,
                tw.id AS typeworker_id,
                tw.name AS typeworker_name,
                h.id AS hotel_id,
                h.name AS hotel_name,
                h.city,
                c.id AS company_id,
                c.name AS company_name
            FROM workers w
            LEFT JOIN users u ON u.id = w.user_id
            INNER JOIN typesworker tw ON tw.id = w.type_worker_id
            LEFT JOIN hotels h ON h.id = w.hotel_id
            INNER JOIN companies c ON c.id = w.company_id
            WHERE w.id = :worker_id
              AND w.company_id = :company_id
            LIMIT 1
        ";

        $statement = $this->connection->prepare($sql);
        $statement->execute([
            'worker_id' => $workerId,
            'company_id' => $companyId,
        ]);

        $worker = $statement->fetch();

        return $worker !== false ? $worker : null;
    }

    /**
     * Retourne les femmes de chambre d'un hôtel.
     */
    public function findStaffByHotel(int $hotelId, int $companyId): array
    {
        $sql = "
            SELECT
                id,
                firstname,
                lastname
            FROM workers
            WHERE hotel_id = :hotel_id
              AND company_id = :company_id
              AND type_worker_id = 3
            ORDER BY lastname, firstname
        ";

        $statement = $this->connection->prepare($sql);
        $statement->execute([
            'hotel_id' => $hotelId,
            'company_id' => $companyId,
        ]);

        return $statement->fetchAll();
    }

    /**
    * Retourne les statistiques du planning par femme de chambre.
    *
    * Seules les femmes de chambre actives et non en congé
    * à la date demandée sont retournées.
    * Les états sont calculés à partir des chambres planifiées.
    */
    public function findPlanningStatsByHotel(
        int $hotelId,
        int $companyId,
        string $date
    ): array {
        $statementStates = $this->connection->query("
            SELECT id, name
            FROM statesroom
            ORDER BY id
        ");

        $allStates = $statementStates->fetchAll(PDO::FETCH_KEY_PAIR);

        $sqlWorkers = "
            SELECT
                w.id AS worker_id,
                w.firstname,
                w.lastname
            FROM workers w
            WHERE w.hotel_id = :hotel_id
                AND w.company_id = :company_id
                AND w.type_worker_id = 3
                AND w.is_active = 1
                AND NOT EXISTS (
                    SELECT 1
                    FROM holidays h
                    WHERE h.worker_id = w.id
                        AND :date BETWEEN h.start_date AND h.end_date
                )
            ORDER BY w.lastname, w.firstname
        ";

        $statementWorkers = $this->connection->prepare($sqlWorkers);
        $statementWorkers->execute([
            'hotel_id' => $hotelId,
            'company_id' => $companyId,
            'date' => $date,
        ]);

        $workers = $statementWorkers->fetchAll();

        if ($workers === []) {
            return [];
        }

        $sqlStats = "
            SELECT
                sr.name AS state_room_name,
                COUNT(*) AS total
            FROM planning p
            INNER JOIN rooms r
                ON r.id = p.room_id
                AND r.hotel_id = p.hotel_id
            INNER JOIN statesroom sr
                ON sr.id = r.state_room_id
            WHERE p.hotel_id = :hotel_id
              AND p.worker_id = :worker_id
              AND p.date = :date
            GROUP BY sr.name
        ";

        $statementStats = $this->connection->prepare($sqlStats);

        $result = [];

        foreach ($workers as $worker) {
            $statementStats->execute([
                'hotel_id' => $hotelId,
                'worker_id' => $worker['worker_id'],
                'date' => $date,
            ]);

            $stats = $statementStats->fetchAll();

            $statesSummary = array_fill_keys(
                array_values($allStates),
                0
            );

            $totalRooms = 0;

            foreach ($stats as $row) {
                $total = (int) $row['total'];

                $statesSummary[$row['state_room_name']] = $total;
                $totalRooms += $total;
            }

            $result[] = [
                'worker_id' => $worker['worker_id'],
                'lastname' => $worker['lastname'],
                'firstname' => $worker['firstname'],
                'total_rooms' => $totalRooms,
                'states_summary' => $statesSummary,
            ];
        }

        return $result;
    }

    /**
     * Vérifie qu'un hôtel appartient à une entreprise.
     */
    public function hotelBelongsToCompany(
        int $hotelId,
        int $companyId
    ): bool {
        $statement = $this->connection->prepare("
            SELECT 1
            FROM hotels
            WHERE id = :hotel_id
              AND company_id = :company_id
            LIMIT 1
        ");

        $statement->execute([
            'hotel_id' => $hotelId,
            'company_id' => $companyId,
        ]);

        return $statement->fetchColumn() !== false;
    }

    /**
     * Crée le compte utilisateur et l'employé dans une transaction.
     */
    public function createWithUser(array $data): int
    {
        try {
            $this->connection->beginTransaction();

            $statementUser = $this->connection->prepare("
                INSERT INTO users (username, password)
                VALUES (:username, :password)
            ");

            $statementUser->execute([
                'username' => $data['username'],
                'password' => $data['password_hash'],
            ]);

            $userId = (int) $this->connection->lastInsertId();

            $statementWorker = $this->connection->prepare("
                INSERT INTO workers (
                    lastname,
                    firstname,
                    phone,
                    email,
                    is_active,
                    user_id,
                    type_worker_id,
                    company_id,
                    hotel_id
                ) VALUES (
                    :lastname,
                    :firstname,
                    :phone,
                    :email,
                    :is_active,
                    :user_id,
                    :type_worker_id,
                    :company_id,
                    :hotel_id
                )
            ");

            $statementWorker->execute([
                'lastname' => $data['lastname'],
                'firstname' => $data['firstname'],
                'phone' => $data['phone'],
                'email' => $data['email'],
                'is_active' => 1,
                'user_id' => $userId,
                'type_worker_id' => $data['type_worker_id'],
                'company_id' => $data['company_id'],
                'hotel_id' => $data['hotel_id'],
            ]);

            $workerId = (int) $this->connection->lastInsertId();

            $this->connection->commit();

            return $workerId;

        } catch (PDOException $exception) {
            if ($this->connection->inTransaction()) {
                $this->connection->rollBack();
            }

            throw $exception;
        }
    }

    /**
     * Modifie les informations professionnelles d'un employé.
     */
    public function updateById(
        int $workerId,
        int $companyId,
        array $data
    ): bool {
        $sql = "
            UPDATE workers
            SET
                lastname = :lastname,
                firstname = :firstname,
                phone = :phone,
                email = :email,
                is_active = :is_active,
                type_worker_id = :type_worker_id,
                hotel_id = :hotel_id
            WHERE id = :worker_id
              AND company_id = :company_id
        ";

        $statement = $this->connection->prepare($sql);

        return $statement->execute([
            'lastname' => $data['lastname'],
            'firstname' => $data['firstname'],
            'phone' => $data['phone'],
            'email' => $data['email'],
            'is_active' => $data['is_active'],
            'type_worker_id' => $data['type_worker_id'],
            'hotel_id' => $data['hotel_id'],
            'worker_id' => $workerId,
            'company_id' => $companyId,
        ]);
    }

    /**
     * Supprime l'employé et son compte si aucune donnée ne le référence.
     *
     * La suppression de l'enregistrement photo est coordonnée dans
     * la transaction. Le fichier physique est supprimé après validation
     * uniquement s'il se trouve dans storage/uploads.
     */
    public function deleteById(int $workerId, int $companyId): bool
    {
        try {
            $this->connection->beginTransaction();

            $statementWorker = $this->connection->prepare("
                SELECT id, user_id
                FROM workers
                WHERE id = :worker_id
                  AND company_id = :company_id
                LIMIT 1
                FOR UPDATE
            ");

            $statementWorker->execute([
                'worker_id' => $workerId,
                'company_id' => $companyId,
            ]);

            $worker = $statementWorker->fetch();

            if ($worker === false) {
                $this->connection->rollBack();
                return false;
            }

            $userId = (int) $worker['user_id'];

            $statementPhoto = $this->connection->prepare("
                SELECT photo_url
                FROM photosuser
                WHERE user_id = :user_id
                LIMIT 1
            ");

            $statementPhoto->execute([
                'user_id' => $userId,
            ]);

            $photoPath = $statementPhoto->fetchColumn();

            $statementDeletePhoto = $this->connection->prepare("
                DELETE FROM photosuser
                WHERE user_id = :user_id
            ");

            $statementDeletePhoto->execute([
                'user_id' => $userId,
            ]);

            $statementDeleteWorker = $this->connection->prepare("
                DELETE FROM workers
                WHERE id = :worker_id
                  AND company_id = :company_id
            ");

            $statementDeleteWorker->execute([
                'worker_id' => $workerId,
                'company_id' => $companyId,
            ]);

            if ($statementDeleteWorker->rowCount() === 0) {
                $this->connection->rollBack();
                return false;
            }

            $statementDeleteUser = $this->connection->prepare("
                DELETE FROM users
                WHERE id = :user_id
            ");

            $statementDeleteUser->execute([
                'user_id' => $userId,
            ]);

            $this->connection->commit();

            if (is_string($photoPath) && $photoPath !== '') {
                $this->deleteStoredPhoto($photoPath);
            }

            return true;

        } catch (PDOException $exception) {
            if ($this->connection->inTransaction()) {
                $this->connection->rollBack();
            }

            throw $exception;
        }
    }

    /**
     * Supprime un fichier photo uniquement s'il est stocké dans uploads.
     */
    private function deleteStoredPhoto(string $photoPath): void
    {
        $uploadDirectory = realpath(
            dirname(__DIR__, 2) . '/storage/uploads'
        );

        if ($uploadDirectory === false) {
            return;
        }

        $candidate = realpath(
            dirname(__DIR__, 2) . '/' . ltrim($photoPath, '/\\')
        );

        if ($candidate === false || !is_file($candidate)) {
            return;
        }

        $prefix = $uploadDirectory . DIRECTORY_SEPARATOR;

        if (str_starts_with($candidate, $prefix)) {
            @unlink($candidate);
        }
    }
}

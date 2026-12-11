<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - TYPE WORKER REPOSITORY
|--------------------------------------------------------------------------
| Accès aux données des types de travailleurs.
| Les types sont des données fixes, consultables uniquement.
*/

final class TypeWorkerRepository
{
    private PDO $pdo;

    /**
     * Initialise la connexion à la base de données.
     */
    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getConnection();
    }

    /**
     * Récupère tous les types de travailleurs.
     */
    public function findAll(): array
    {
        $stmt = $this->pdo->query(
            "SELECT id, name
             FROM typesworker
             ORDER BY id ASC"
        );

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

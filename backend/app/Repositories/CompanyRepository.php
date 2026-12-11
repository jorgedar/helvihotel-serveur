<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - COMPANY REPOSITORY
|--------------------------------------------------------------------------
| Centralise les opérations SQL liées aux entreprises.
| Utilise la connexion PDO unique fournie par Database.
*/

final class CompanyRepository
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
     * Recherche une entreprise par son identifiant.
     *
     * @return array|null Données de l'entreprise ou null si introuvable.
     */
    public function findById(int $companyId): ?array
    {
        $sql = "
            SELECT
                id,
                name,
                address,
                zipcode,
                city,
                country,
                phone,
                email,
                created_at,
                is_active
            FROM companies
            WHERE id = :company_id
            LIMIT 1
        ";

        $statement = $this->connection->prepare($sql);

        $statement->execute([
            'company_id' => $companyId,
        ]);

        $company = $statement->fetch();

        return $company !== false ? $company : null;
    }

    /**
     * Modifie les informations autorisées d'une entreprise.
     *
     * Les colonnes SQL sont limitées à une liste fixe afin d'éviter
     * toute injection SQL via les noms de champs.
     */
    public function updateById(int $companyId, array $data): bool
    {
        $allowedFields = [
            'name',
            'address',
            'zipcode',
            'city',
            'country',
            'phone',
            'email',
        ];

        $updates = [];
        $parameters = [
            'company_id' => $companyId,
        ];

        foreach ($allowedFields as $field) {
            if (array_key_exists($field, $data)) {
                $updates[] = "{$field} = :{$field}";
                $parameters[$field] = $data[$field];
            }
        }

        if ($updates === []) {
            return false;
        }

        $sql = "
            UPDATE companies
            SET " . implode(', ', $updates) . "
            WHERE id = :company_id
        ";

        $statement = $this->connection->prepare($sql);

        return $statement->execute($parameters);
    }
}

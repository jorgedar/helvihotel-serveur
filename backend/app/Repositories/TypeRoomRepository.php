<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

final class TypeRoomRepository
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getConnection();
    }

    /**
     * Récupère tous les types de chambre.
     */
    public function findAll(): array
    {
        $stmt = $this->pdo->query(
            "SELECT id, name
             FROM typesroom
             ORDER BY id ASC"
        );

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Récupère un type de chambre par son identifiant.
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT id, name
             FROM typesroom
             WHERE id = :id
             LIMIT 1"
        );

        $stmt->execute([
            'id' => $id,
        ]);

        $typeRoom = $stmt->fetch(PDO::FETCH_ASSOC);

        return $typeRoom ?: null;
    }

    /**
     * Vérifie si un nom existe déjà.
     *
     * L'identifiant courant peut être exclu lors d'une modification.
     */
    public function nameExists(
        string $name,
        ?int $excludeId = null
    ): bool {
        $sql = "
            SELECT id
            FROM typesroom
            WHERE name = :name
        ";

        $params = [
            'name' => $name,
        ];

        if ($excludeId !== null) {
            $sql .= " AND id != :exclude_id";
            $params['exclude_id'] = $excludeId;
        }

        $sql .= " LIMIT 1";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetch(PDO::FETCH_ASSOC) !== false;
    }

    /**
     * Crée un type de chambre.
     */
    public function create(string $name): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO typesroom (name)
             VALUES (:name)"
        );

        $stmt->execute([
            'name' => $name,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Modifie un type de chambre.
     */
    public function update(int $id, string $name): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE typesroom
             SET name = :name
             WHERE id = :id"
        );

        $stmt->execute([
            'id' => $id,
            'name' => $name,
        ]);
    }

    /**
     * Supprime un type de chambre.
     *
     * Retourne false si aucune ligne n'a été supprimée.
     */
    public function delete(int $id): bool
    {
        $stmt = $this->pdo->prepare(
            "DELETE FROM typesroom
             WHERE id = :id"
        );

        $stmt->execute([
            'id' => $id,
        ]);

        return $stmt->rowCount() > 0;
    }
}
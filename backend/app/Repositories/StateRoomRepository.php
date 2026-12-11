<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

final class StateRoomRepository
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getConnection();
    }

    /**
     * Récupère tous les états de chambre.
     */
    public function findAll(): array
    {
        $stmt = $this->pdo->query(
            "SELECT id, name
             FROM statesroom
             ORDER BY id ASC"
        );

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Récupère un état par son identifiant.
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT id, name
             FROM statesroom
             WHERE id = :id
             LIMIT 1"
        );

        $stmt->execute([
            'id' => $id,
        ]);

        $stateRoom = $stmt->fetch(PDO::FETCH_ASSOC);

        return $stateRoom ?: null;
    }

    /**
     * Vérifie si un nom est déjà utilisé.
     *
     * Lors d'une modification, l'état courant est exclu.
     */
    public function nameExists(
        string $name,
        ?int $excludeId = null
    ): bool {
        $sql = "
            SELECT id
            FROM statesroom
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
     * Crée un nouvel état de chambre.
     */
    public function create(string $name): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO statesroom (name)
             VALUES (:name)"
        );

        $stmt->execute([
            'name' => $name,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Modifie le nom d'un état.
     *
     * Retourne false si aucune ligne n'a été modifiée.
     */
    public function update(int $id, string $name): bool
    {
        $stmt = $this->pdo->prepare(
            "UPDATE statesroom
             SET name = :name
             WHERE id = :id"
        );

        $stmt->execute([
            'id' => $id,
            'name' => $name,
        ]);

        return $stmt->rowCount() > 0;
    }

    /**
     * Supprime un état de chambre.
     *
     * Retourne false si aucune ligne n'a été supprimée.
     */
    public function delete(int $id): bool
    {
        $stmt = $this->pdo->prepare(
            "DELETE FROM statesroom
             WHERE id = :id"
        );

        $stmt->execute([
            'id' => $id,
        ]);

        return $stmt->rowCount() > 0;
    }
}
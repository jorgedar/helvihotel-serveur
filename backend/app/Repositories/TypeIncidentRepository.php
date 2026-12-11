<?php
/**
 * Accès aux données des types d'incidents.
 */
namespace App\Repositories;

use PDO;

class TypeIncidentRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function findAll(): array
    {
        $stmt = $this->pdo->query(
            'SELECT id, name FROM typesincident ORDER BY name ASC'
        );

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, name FROM typesincident WHERE id = :id LIMIT 1'
        );

        $stmt->execute(['id' => $id]);

        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        return $result ?: null;
    }

    public function create(string $name): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO typesincident (name) VALUES (:name)'
        );

        $stmt->execute(['name' => $name]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, string $name): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE typesincident SET name = :name WHERE id = :id'
        );

        $stmt->execute([
            'id' => $id,
            'name' => $name,
        ]);

        return $stmt->rowCount() > 0 || $this->findById($id) !== null;
    }

    public function delete(int $id): bool
    {
        $stmt = $this->pdo->prepare(
            'DELETE FROM typesincident WHERE id = :id'
        );

        $stmt->execute(['id' => $id]);

        return $stmt->rowCount() > 0;
    }
}
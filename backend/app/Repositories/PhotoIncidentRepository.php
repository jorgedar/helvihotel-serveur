<?php
/**
 * Accès aux photos enregistrées pour les incidents.
 */
namespace App\Repositories;

use PDO;

class PhotoIncidentRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function findByIncidentId(int $incidentId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, photo_url, created_at, incident_id
             FROM photosincident
             WHERE incident_id = :incident_id
             ORDER BY created_at ASC, id ASC'
        );

        $stmt->execute(['incident_id' => $incidentId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findById(int $photoId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, photo_url, incident_id
             FROM photosincident
             WHERE id = :photo_id
             LIMIT 1'
        );

        $stmt->execute(['photo_id' => $photoId]);

        $photo = $stmt->fetch(PDO::FETCH_ASSOC);

        return $photo ?: null;
    }

    public function create(string $photoUrl, int $incidentId): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO photosincident
                (photo_url, incident_id, created_at)
             VALUES
                (:photo_url, :incident_id, NOW())'
        );

        $stmt->execute([
            'photo_url' => $photoUrl,
            'incident_id' => $incidentId,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function delete(int $photoId): bool
    {
        $stmt = $this->pdo->prepare(
            'DELETE FROM photosincident WHERE id = :photo_id'
        );

        $stmt->execute(['photo_id' => $photoId]);

        return $stmt->rowCount() > 0;
    }
}
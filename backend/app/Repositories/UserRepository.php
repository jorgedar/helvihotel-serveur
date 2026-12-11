<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

final class UserRepository
{
    private PDO $connection;

    public function __construct()
    {
        $this->connection = Database::getConnection();
    }

    /**
     * Vérifie si un username est déjà utilisé par un autre compte.
     */
    public function usernameExists(
        string $username,
        int $userId
    ): bool {
        $sql = '
            SELECT id
            FROM users
            WHERE username = :username
              AND id <> :user_id
            LIMIT 1
        ';

        $statement = $this->connection->prepare($sql);

        $statement->execute([
            'username' => $username,
            'user_id' => $userId,
        ]);

        return $statement->fetch() !== false;
    }

    /**
     * Modifie le username d'un utilisateur.
     */
    public function updateUsername(
        int $userId,
        string $username
    ): void {
        $sql = '
            UPDATE users
            SET username = :username
            WHERE id = :user_id
        ';

        $statement = $this->connection->prepare($sql);

        $statement->execute([
            'username' => $username,
            'user_id' => $userId,
        ]);
    }

    /**
     * Modifie le mot de passe déjà haché d'un utilisateur.
     */
    public function updatePassword(
        int $userId,
        string $passwordHash
    ): void {
        $sql = '
            UPDATE users
            SET password = :password
            WHERE id = :user_id
        ';

        $statement = $this->connection->prepare($sql);

        $statement->execute([
            'password' => $passwordHash,
            'user_id' => $userId,
        ]);
    }

    /**
     * Récupère le hash du mot de passe d'un utilisateur.
     */
    public function findPasswordHashByUserId(int $userId): ?string
    {
        $sql = '
            SELECT password
            FROM users
            WHERE id = :user_id
            LIMIT 1
        ';
    
        $statement = $this->connection->prepare($sql);
    
        $statement->execute([
            'user_id' => $userId,
        ]);
    
        $passwordHash = $statement->fetchColumn();
    
        return $passwordHash !== false
            ? (string) $passwordHash
            : null;
    }

    /**
     * Récupère la photo actuelle d'un utilisateur.
     */
    public function findPhotoByUserId(int $userId): ?array
    {
        $sql = '
            SELECT id, photo_url, user_id, created_at
            FROM photosuser
            WHERE user_id = :user_id
            LIMIT 1
        ';

        $statement = $this->connection->prepare($sql);

        $statement->execute([
            'user_id' => $userId,
        ]);

        $photo = $statement->fetch(PDO::FETCH_ASSOC);

        return $photo ?: null;
    }

    /**
     * Ajoute ou remplace la photo d'un utilisateur.
     */
    public function savePhoto(
        int $userId,
        string $photoUrl
    ): void {
        $sql = '
            INSERT INTO photosuser (photo_url, user_id, created_at)
            VALUES (:photo_url, :user_id, NOW())
            ON DUPLICATE KEY UPDATE
                photo_url = VALUES(photo_url),
                created_at = NOW()
        ';

        $statement = $this->connection->prepare($sql);

        $statement->execute([
            'photo_url' => $photoUrl,
            'user_id' => $userId,
        ]);
    }

    /**
     * Supprime l'enregistrement de la photo d'un utilisateur.
     */
    public function deletePhotoByUserId(int $userId): void
    {
        $sql = '
            DELETE FROM photosuser
            WHERE user_id = :user_id
        ';

        $statement = $this->connection->prepare($sql);

        $statement->execute([
            'user_id' => $userId,
        ]);
    }
}

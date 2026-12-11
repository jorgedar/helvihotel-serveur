<?php

/*
 * Description: Centralise les opérations SQL liées aux sessions
 *   d'authentification des utilisateurs.
 *
 *   Crée les sessions, recherche les sessions actives, actualise
 *   leur dernière activité et permet leur révocation.
 *   Les tokens bruts ne sont jamais transmis ni stockés ici.
 */

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PDO;

final class SessionRepository
{
    private PDO $connection;

    /**
     * Initialise le repository avec la connexion PDO unique.
     */
    public function __construct()
    {
        $this->connection = Database::getConnection();
    }

    /**
     * Crée une nouvelle session utilisateur.
     *
     * Seul le hash SHA-256 du token est enregistré.
     *
     * @return int Identifiant de la session créée.
     */
    public function create(
        int $userId,
        string $tokenHash,
        DateTimeImmutable $expiresAt
    ): int {
        if ($userId <= 0) {
            throw new InvalidArgumentException(
                'Invalid user identifier.'
            );
        }

        if (!preg_match('/^[a-f0-9]{64}$/', $tokenHash)) {
            throw new InvalidArgumentException(
                'Invalid session token hash.'
            );
        }

        $utc = new DateTimeZone('UTC');

        $expiresAtUtc = $expiresAt
            ->setTimezone($utc)
            ->format('Y-m-d H:i:s');

        $sql = '
            INSERT INTO user_sessions (
                user_id,
                token_hash,
                created_at,
                expires_at
            ) VALUES (
                :user_id,
                :token_hash,
                UTC_TIMESTAMP(),
                :expires_at
            )
        ';

        $statement = $this->connection->prepare($sql);

        $statement->execute([
            'user_id'    => $userId,
            'token_hash' => $tokenHash,
            'expires_at' => $expiresAtUtc,
        ]);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * Recherche une session dont le token est actif.
     *
     * Une session expirée ou révoquée n'est jamais retournée.
     */
    public function findActiveByTokenHash(
        string $tokenHash
    ): ?array {
        if (!preg_match('/^[a-f0-9]{64}$/', $tokenHash)) {
            return null;
        }

        $sql = '
            SELECT
                id,
                user_id,
                created_at,
                expires_at,
                last_used_at
            FROM user_sessions
            WHERE token_hash = :token_hash
              AND revoked_at IS NULL
              AND expires_at > UTC_TIMESTAMP()
            LIMIT 1
        ';

        $statement = $this->connection->prepare($sql);

        $statement->execute([
            'token_hash' => $tokenHash,
        ]);

        $session = $statement->fetch();

        return $session !== false ? $session : null;
    }

    /**
     * Actualise la date de dernière activité d'une session.
     *
     * Cette opération ne prolonge pas sa date d'expiration.
     */
    public function updateLastUsedAt(int $sessionId): void
    {
        if ($sessionId <= 0) {
            return;
        }

        $sql = '
            UPDATE user_sessions
            SET last_used_at = UTC_TIMESTAMP()
            WHERE id = :session_id
              AND revoked_at IS NULL
              AND expires_at > UTC_TIMESTAMP()
        ';

        $statement = $this->connection->prepare($sql);

        $statement->execute([
            'session_id' => $sessionId,
        ]);
    }

    /**
     * Révoque une session à partir de son identifiant.
     *
     * Une session déjà révoquée reste inchangée.
     */
    public function revokeById(int $sessionId): void
    {
        if ($sessionId <= 0) {
            return;
        }

        $sql = '
            UPDATE user_sessions
            SET revoked_at = UTC_TIMESTAMP()
            WHERE id = :session_id
              AND revoked_at IS NULL
        ';

        $statement = $this->connection->prepare($sql);

        $statement->execute([
            'session_id' => $sessionId,
        ]);
    }


    /**
     * Révoque toutes les sessions actives d'un utilisateur.
     */
    public function revokeAllByUserId(int $userId): void
    {
        if ($userId <= 0) {
            return;
        }
    
        $sql = '
            UPDATE user_sessions
            SET revoked_at = UTC_TIMESTAMP()
            WHERE user_id = :user_id
              AND revoked_at IS NULL
        ';
    
        $statement = $this->connection->prepare($sql);
    
        $statement->execute([
            'user_id' => $userId,
        ]);
    }

    /**
     * Révoque toutes les sessions actives d'un utilisateur,
     * sauf la session actuellement utilisée.
     */
    public function revokeAllExceptTokenHash(
        int $userId,
        string $currentTokenHash
    ): void {
        if ($userId <= 0) {
            return;
        }

        if (!preg_match('/^[a-f0-9]{64}$/', $currentTokenHash)) {
            throw new InvalidArgumentException(
                'Invalid session token hash.'
            );
        }

        $sql = '
            UPDATE user_sessions
            SET revoked_at = UTC_TIMESTAMP()
            WHERE user_id = :user_id
              AND revoked_at IS NULL
              AND token_hash <> :token_hash
        ';

        $statement = $this->connection->prepare($sql);

        $statement->execute([
            'user_id' => $userId,
            'token_hash' => $currentTokenHash,
        ]);
    }

}
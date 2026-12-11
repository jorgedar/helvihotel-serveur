<?php

/*
 * Description: Vérifie les opérations du SessionRepository
 *   avec une transaction annulée à la fin du test.
 *
 *   Teste la création, la recherche, l'actualisation et la
 *   révocation d'une session sans conserver de données de test.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/init.php';

use App\Core\Auth;
use App\Core\Database;
use App\Repositories\SessionRepository;

$connection = Database::getConnection();

try {
    $connection->beginTransaction();

    $repository = new SessionRepository();

    // Utilisateur existant dans la base de test.
    $userId = 1;

    // Génération d'un token temporaire.
    $token = Auth::generateToken();
    $tokenHash = Auth::hashToken($token);

    // Expiration fixe à 7 jours.
    $expiresAt = (new DateTimeImmutable(
        'now',
        new DateTimeZone('UTC')
    ))->modify('+7 days');

    // 1. Création de la session.
    $sessionId = $repository->create(
        $userId,
        $tokenHash,
        $expiresAt
    );

    if ($sessionId <= 0) {
        throw new RuntimeException(
            'Session creation failed.'
        );
    }

    echo "OK - Session created: {$sessionId}<br>";

    // 2. Recherche de la session active.
    $session = $repository->findActiveByTokenHash(
        $tokenHash
    );

    if ($session === null) {
        throw new RuntimeException(
            'Active session not found.'
        );
    }

    if ((int) $session['user_id'] !== $userId) {
        throw new RuntimeException(
            'Incorrect session user.'
        );
    }

    echo "OK - Active session found<br>";

    // 3. Actualisation de la dernière activité.
    $repository->updateLastUsedAt($sessionId);

    $statement = $connection->prepare(
        'SELECT last_used_at
         FROM user_sessions
         WHERE id = :id'
    );

    $statement->execute([
        'id' => $sessionId,
    ]);

    $lastUsedAt = $statement->fetchColumn();

    if ($lastUsedAt === false || $lastUsedAt === null) {
        throw new RuntimeException(
            'Last activity was not updated.'
        );
    }

    echo "OK - Last activity updated<br>";

    // 4. Révocation de la session.
    $repository->revokeById($sessionId);

    $session = $repository->findActiveByTokenHash(
        $tokenHash
    );

    if ($session !== null) {
        throw new RuntimeException(
            'Revoked session is still active.'
        );
    }

    echo "OK - Session revoked<br>";

    // Annulation de toutes les modifications du test.
    $connection->rollBack();

    echo "<br><strong>SUCCESS - All tests passed.</strong><br>";
    echo "All test data has been rolled back.";

} catch (Throwable $exception) {
    if ($connection->inTransaction()) {
        $connection->rollBack();
    }

    http_response_code(500);

    echo "TEST FAILED: "
        . htmlspecialchars(
            $exception->getMessage(),
            ENT_QUOTES,
            'UTF-8'
        );
}

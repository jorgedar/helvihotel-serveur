<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Repositories\SessionRepository;
use DateTimeImmutable;
use PDO;
use RuntimeException;

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - AUTH SERVICE
|--------------------------------------------------------------------------
| Centralise la connexion, la vérification des sessions et la déconnexion.
| Vérifie les identifiants et le statut de l'employé, crée les sessions
| sécurisées et récupère les informations de l'utilisateur depuis la base.
|
| L'entreprise est récupérée directement depuis workers.company_id.
| L'hôtel est facultatif pour permettre la création du premier Admin
| d'une entreprise qui ne possède pas encore d'hôtel.
*/

final class AuthService
{
    private PDO $pdo;

    private SessionRepository $sessionRepository;

    public function __construct(
        ?SessionRepository $sessionRepository = null
    ) {
        $this->pdo = Database::getConnection();

        $this->sessionRepository = $sessionRepository
            ?? new SessionRepository();
    }

    /**
     * Connecte un utilisateur et crée une nouvelle session.
     *
     * @return array{
     *     token: string,
     *     expires_at: string,
     *     user: array
     * }
     */
    public function login(
        string $username,
        string $password
    ): array {
        $username = trim($username);

        if ($username === '' || $password === '') {
            throw new RuntimeException(
                'Identifiants invalides.'
            );
        }

        $user = $this->findUserByUsername($username);

        if (
            $user === null
            || !password_verify($password, $user['password'])
        ) {
            throw new RuntimeException(
                'Identifiants invalides ou compte désactivé.'
            );
        }

        // Génération du jeton qui sera transmis une seule fois au frontend.
        $token = Auth::generateToken();

        // Seul le hash du jeton est enregistré en base.
        $tokenHash = Auth::hashToken($token);

        // Durée fixe de la session : 7 jours.
        $expiresAt = (new DateTimeImmutable())
            ->modify('+7 days');

        $this->sessionRepository->create(
            (int) $user['user_id'],
            $tokenHash,
            $expiresAt
        );

        return [
            'token' => $token,
            'expires_at' => $expiresAt->format('Y-m-d H:i:s'),
            'user' => $this->formatUser($user),
        ];
    }

    /**
     * Récupère l'utilisateur associé au jeton Bearer courant.
     *
     * Retourne null si le jeton est absent, invalide ou expiré.
     */
    public function authenticate(): ?array
    {
        $token = Auth::getBearerToken();

        if ($token === null) {
            return null;
        }

        $tokenHash = Auth::hashToken($token);

        $session = $this->sessionRepository
            ->findActiveByTokenHash($tokenHash);

        if ($session === null) {
            return null;
        }

        $user = $this->findUserById(
            (int) $session['user_id']
        );

        if ($user === null) {
            return null;
        }

        $this->sessionRepository->updateLastUsedAt(
            (int) $session['id']
        );

        return $this->formatUser($user);
    }

    /**
     * Révoque uniquement la session associée au jeton courant.
     */
    public function logout(): void
    {
        $token = Auth::getBearerToken();

        if ($token === null) {
            return;
        }

        $tokenHash = Auth::hashToken($token);

        $session = $this->sessionRepository
            ->findActiveByTokenHash($tokenHash);

        if ($session === null) {
            return;
        }

        $this->sessionRepository->revokeById(
            (int) $session['id']
        );
    }

    /**
     * Recherche un utilisateur à partir de son username.
     *
     * L'hôtel est facultatif, mais l'entreprise reste obligatoire.
     */
    private function findUserByUsername(
        string $username
    ): ?array {
        $sql = "
            SELECT
                u.id AS user_id,
                u.username,
                u.password,
                w.id AS worker_id,
                w.firstname,
                w.lastname,
                w.is_active,
                w.type_worker_id,
                tw.name AS type_worker_name,
                w.company_id,
                c.name AS company_name,
                w.hotel_id,
                h.name AS hotel_name,
                (
                    SELECT p.photo_url
                    FROM photosuser p
                    WHERE p.user_id = u.id
                    ORDER BY p.created_at DESC, p.id DESC
                    LIMIT 1
                ) AS photo_url
            FROM users u
            INNER JOIN workers w
                ON w.user_id = u.id
            INNER JOIN typesworker tw
                ON tw.id = w.type_worker_id
            INNER JOIN companies c
                ON c.id = w.company_id
            LEFT JOIN hotels h
                ON h.id = w.hotel_id
            WHERE u.username = :username
            LIMIT 1
        ";

        $stmt = $this->pdo->prepare($sql);

        $stmt->execute([
            'username' => $username,
        ]);

        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        return $user ?: null;
    }

    /**
     * Recherche un utilisateur à partir de son identifiant.
     *
     * L'hôtel est facultatif, mais l'entreprise reste obligatoire.
     */
    private function findUserById(
        int $userId
    ): ?array {
        $sql = "
            SELECT
                u.id AS user_id,
                u.username,
                w.id AS worker_id,
                w.firstname,
                w.lastname,
                w.is_active,
                w.type_worker_id,
                tw.name AS type_worker_name,
                w.company_id,
                c.name AS company_name,
                w.hotel_id,
                h.name AS hotel_name,
                (
                    SELECT p.photo_url
                    FROM photosuser p
                    WHERE p.user_id = u.id
                    ORDER BY p.created_at DESC, p.id DESC
                    LIMIT 1
                ) AS photo_url
            FROM users u
            INNER JOIN workers w
                ON w.user_id = u.id
            INNER JOIN typesworker tw
                ON tw.id = w.type_worker_id
            INNER JOIN companies c
                ON c.id = w.company_id
            LEFT JOIN hotels h
                ON h.id = w.hotel_id
            WHERE u.id = :user_id
            LIMIT 1
        ";

        $stmt = $this->pdo->prepare($sql);

        $stmt->execute([
            'user_id' => $userId,
        ]);

        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        return $user ?: null;
    }

    /**
     * Prépare les informations utilisateur transmises au frontend.
     *
     * Le hotel_id, le hotel_name et la photo_url peuvent être NULL.
     * Ne retourne jamais le mot de passe ni son hash.
     */
    private function formatUser(array $user): array
    {
        return [
            'user_id' => (int) $user['user_id'],
            'username' => $user['username'],
            'worker_id' => (int) $user['worker_id'],
            'firstname' => $user['firstname'],
            'lastname' => $user['lastname'],
            'type_worker_id' => (int) $user['type_worker_id'],
            'type_worker_name' => $user['type_worker_name'],
            'company_id' => (int) $user['company_id'],
            'company_name' => $user['company_name'],
            'hotel_id' => $user['hotel_id'] !== null
                ? (int) $user['hotel_id']
                : null,
            'hotel_name' => $user['hotel_name'],
            'photo_url' => $user['photo_url'] ?? null,
        ];
    }
}

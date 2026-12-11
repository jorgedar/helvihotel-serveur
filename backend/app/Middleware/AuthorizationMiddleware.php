<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Authorization;
use App\Core\Database;
use App\Core\Response;
use PDO;

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - AUTHORIZATION MIDDLEWARE
|--------------------------------------------------------------------------
| Protège les fonctionnalités et les données selon le rôle de l'employé.
| Réutilise Authorization.php pour les vérifications de rôles et contrôle
| les limites d'accès aux hôtels et aux entreprises.
|
| Chaque employé est directement rattaché à une entreprise via company_id.
| Son hotel_id est facultatif uniquement pour le rôle Admin.
|
| Les vérifications sont effectuées côté backend, indépendamment
| des contrôles d'affichage réalisés dans Ionic.
*/

final class AuthorizationMiddleware
{
    /**
     * Authentifie l'utilisateur et vérifie son rôle.
     *
     * Retourne les informations de l'utilisateur si son rôle est autorisé.
     */
    public static function requireRole(int $roleId): array
    {
        $user = AuthMiddleware::requireAuthenticated();

        Authorization::requireRole($user, $roleId);

        return $user;
    }

    /**
     * Authentifie l'utilisateur et vérifie qu'il possède au moins
     * un des rôles autorisés.
     *
     * Utile lorsqu'une fonctionnalité est accessible à plusieurs rôles.
     */
    public static function requireAnyRole(array $roleIds): array
    {
        $user = AuthMiddleware::requireAuthenticated();

        Authorization::requireAnyRole($user, $roleIds);

        return $user;
    }

    /**
     * Vérifie qu'un utilisateur peut accéder à un hôtel.
     *
     * L'Admin peut accéder à tous les hôtels de son entreprise,
     * même s'il ne possède aucun hôtel de rattachement.
     *
     * Les autres employés sont limités à leur propre hôtel.
     *
     * Cette méthode ne remplace pas les contrôles de périmètre
     * à effectuer directement dans les requêtes SQL métier.
     */
    public static function requireHotelAccess(
        array $user,
        int $hotelId
    ): void {
        if ($hotelId <= 0) {
            Response::error(
                'Identifiant hôtel invalide.',
                400
            );
        }

        $pdo = Database::getConnection();

        $stmt = $pdo->prepare(
            "SELECT company_id
             FROM hotels
             WHERE id = :hotel_id
             LIMIT 1"
        );

        $stmt->execute([
            'hotel_id' => $hotelId,
        ]);

        $hotel = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$hotel) {
            Response::error(
                'Hôtel introuvable.',
                404
            );
        }

        $userRoleId = (int) $user['type_worker_id'];

        // L'Admin peut accéder à tous les hôtels de son entreprise.
        if ($userRoleId === Authorization::ROLE_ADMIN) {
            if (
                (int) $hotel['company_id']
                !== (int) $user['company_id']
            ) {
                Response::error(
                    'Vous ne disposez pas des autorisations nécessaires.',
                    403
                );
            }

            return;
        }

        // Les autres employés restent limités à leur hôtel.
        if (
            (int) $hotelId !== (int) $user['hotel_id']
        ) {
            Response::error(
                'Vous ne disposez pas des autorisations nécessaires.',
                403
            );
        }
    }

    /**
     * Vérifie qu'un utilisateur peut accéder aux données
     * d'une entreprise.
     *
     * Chaque employé est directement rattaché à une entreprise
     * via workers.company_id, indépendamment de son hotel_id.
     */
    public static function requireCompanyAccess(
        array $user,
        int $companyId
    ): void {
        if ($companyId <= 0) {
            Response::error(
                'Identifiant entreprise invalide.',
                400
            );
        }

        if (
            $companyId !== (int) $user['company_id']
        ) {
            Response::error(
                'Vous ne disposez pas des autorisations nécessaires.',
                403
            );
        }
    }
}

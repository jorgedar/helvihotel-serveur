<?php

declare(strict_types=1);

namespace App\Core;

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - AUTHORIZATION
|--------------------------------------------------------------------------
| Centralise les contrôles d'autorisation des utilisateurs.
| Vérifie les rôles nécessaires pour accéder aux fonctionnalités de l'API.
| Les contrôles de périmètre (entreprise, hôtel et affectations) seront
| également gérés ici lorsque l'utilisateur connecté sera identifié.
*/

final class Authorization
{
    // Identifiants des rôles définis dans la table typesworker.
    public const ROLE_ADMIN = 1;
    public const ROLE_GOUVERNANTE = 2;
    public const ROLE_FEMME_CHAMBRE = 3;
    public const ROLE_TECHNICIEN = 4;

    /**
     * Vérifie si l'utilisateur possède un rôle précis.
     *
     * Le tableau utilisateur doit contenir type_worker_id.
     */
    public static function hasRole(
        array $user,
        int $roleId
    ): bool {
        return isset($user['type_worker_id'])
            && (int) $user['type_worker_id'] === $roleId;
    }

    /**
     * Vérifie si l'utilisateur possède au moins un des rôles autorisés.
     */
    public static function hasAnyRole(
        array $user,
        array $roleIds
    ): bool {
        foreach ($roleIds as $roleId) {
            if (
                is_int($roleId)
                && self::hasRole($user, $roleId)
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Refuse l'accès si l'utilisateur ne possède pas le rôle demandé.
     */
    public static function requireRole(
        array $user,
        int $roleId
    ): void {
        if (!self::hasRole($user, $roleId)) {
            Response::error(
                'Vous ne disposez pas des autorisations nécessaires.',
                403
            );
        }
    }

    /**
     * Refuse l'accès si l'utilisateur ne possède aucun des rôles autorisés.
     */
    public static function requireAnyRole(
        array $user,
        array $roleIds
    ): void {
        if (!self::hasAnyRole($user, $roleIds)) {
            Response::error(
                'Vous ne disposez pas des autorisations nécessaires.',
                403
            );
        }
    }
}

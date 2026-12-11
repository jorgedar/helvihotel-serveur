<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Response;
use App\Services\AuthService;

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - AUTH MIDDLEWARE
|--------------------------------------------------------------------------
| Protège les endpoints nécessitant une authentification.
| Vérifie le jeton Bearer à travers AuthService et récupère les informations
| actuelles de l'employé connecté.
| Retourne une erreur HTTP 401 si la session est absente ou invalide.
*/

final class AuthMiddleware
{
    /**
     * Vérifie l'authentification et retourne l'utilisateur connecté.
     *
     * Cette méthode doit être appelée au début de chaque endpoint protégé.
     * Si le jeton est absent, invalide, expiré ou révoqué, la requête
     * est immédiatement interrompue avec une réponse HTTP 401.
     *
     * @return array Informations de l'utilisateur authentifié.
     */
    public static function requireAuthenticated(): array
    {
        $authService = new AuthService();

        $user = $authService->authenticate();

        if ($user === null) {
            Response::error(
                'Authentification requise ou session invalide.',
                401
            );
        }

        return $user;
    }
}

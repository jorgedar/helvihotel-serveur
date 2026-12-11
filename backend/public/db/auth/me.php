<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - AUTH ME
|--------------------------------------------------------------------------
| Endpoint HTTP de récupération de l'utilisateur connecté.
| Délègue la vérification du jeton Bearer à AuthMiddleware et retourne
| les informations actuelles de l'employé, de son hôtel et de son entreprise.
*/

require_once dirname(__DIR__, 3) . '/init.php';

use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;

if (Request::getMethod() !== 'GET') {
    Response::error(
        'Méthode HTTP non autorisée.',
        405
    );
}

// Vérifie le jeton Bearer et récupère l'utilisateur connecté.
$user = AuthMiddleware::requireAuthenticated();

Response::success(
    'Utilisateur connecté.',
    [
        'user' => $user,
    ]
);

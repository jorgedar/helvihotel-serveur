<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - AUTH LOGOUT
|--------------------------------------------------------------------------
| Endpoint HTTP de déconnexion.
| Vérifie la session Bearer courante et demande à AuthService
| de révoquer uniquement cette session.
*/

require_once dirname(__DIR__, 3) . '/init.php';

use App\Core\Request;
use App\Core\Response;
use App\Services\AuthService;

if (Request::getMethod() !== 'POST') {
    Response::error(
        'Méthode HTTP non autorisée.',
        405
    );
}

$authService = new AuthService();

// Vérifie que le jeton correspond à une session active.
$user = $authService->authenticate();

if ($user === null) {
    Response::error(
        'Authentification requise ou session invalide.',
        401
    );
}

// Révoque uniquement la session associée au jeton courant.
$authService->logout();

Response::success(
    'Déconnexion réussie.'
);

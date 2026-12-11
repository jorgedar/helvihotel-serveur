<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - WORKERS LIST TYPE STAFF
|--------------------------------------------------------------------------
| Retourne les femmes de chambre d'un hôtel.
| Accessible à l'Admin et à la Gouvernante selon leur périmètre.
*/

require_once dirname(__DIR__, 3) . '/init.php';

use App\Controllers\WorkerController;
use App\Core\Request;
use App\Core\Response;
use App\Core\Authorization;
use App\Middleware\AuthorizationMiddleware;

// Vérifie la méthode HTTP.
if (Request::getMethod() !== 'GET') {
    Response::error('Méthode HTTP non autorisée.', 405);
}

// Vérifie le rôle de l'utilisateur.
$user = AuthorizationMiddleware::requireAnyRole([
    Authorization::ROLE_ADMIN,
    Authorization::ROLE_GOUVERNANTE,
]);

// Récupère et valide l'identifiant de l'hôtel.
$hotelId = filter_var(
    Request::getQueryParam('id'),
    FILTER_VALIDATE_INT
);

if ($hotelId === false || $hotelId === null || $hotelId <= 0) {
    Response::error('Identifiant hôtel invalide ou manquant.', 400);
}

// Vérifie le périmètre d'accès à l'hôtel.
AuthorizationMiddleware::requireHotelAccess($user, $hotelId);

// Récupère les femmes de chambre.
$controller = new WorkerController();
$controller->listStaffByHotel($user, $hotelId);

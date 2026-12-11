<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - WORKERS LIST BY HOTEL
|--------------------------------------------------------------------------
| Retourne les employés d'un hôtel.
| L'accès est limité selon le rôle et le périmètre de l'utilisateur.
*/

require_once dirname(__DIR__, 3) . '/init.php';

use App\Controllers\WorkerController;
use App\Core\Request;
use App\Core\Response;
use App\Core\Authorization;
use App\Middleware\AuthorizationMiddleware;

// Vérifier la méthode HTTP.
if (Request::getMethod() !== 'GET') {
    Response::error('Méthode HTTP non autorisée.', 405);
}

// Vérifier le rôle de l'utilisateur.
$user = AuthorizationMiddleware::requireAnyRole([
    Authorization::ROLE_ADMIN,
    Authorization::ROLE_GOUVERNANTE
]);

// Récupérer et valider l'identifiant de l'hôtel.
$hotelId = filter_var(
    Request::getQueryParam('id'),
    FILTER_VALIDATE_INT
);

if ($hotelId === false || $hotelId === null || $hotelId <= 0) {
    Response::error('Identifiant hôtel invalide ou manquant.', 400);
}

// Vérifier que l'utilisateur peut accéder à cet hôtel.
AuthorizationMiddleware::requireHotelAccess($user, $hotelId);

// Récupérer les employés de l'hôtel.
$controller = new WorkerController();
$controller->listByHotel($user, $hotelId);
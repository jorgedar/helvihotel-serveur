<?php

declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/init.php';

use App\Core\Request;
use App\Core\Response;
use App\Core\Authorization;
use App\Middleware\AuthMiddleware;
use App\Middleware\AuthorizationMiddleware;
use App\Controllers\HotelController;

if (Request::getMethod() !== 'GET') {
    Response::error('Méthode HTTP non autorisée.', 405);
}

$user = AuthMiddleware::requireAuthenticated();

Authorization::requireAnyRole($user, [
    Authorization::ROLE_ADMIN,
    Authorization::ROLE_GOUVERNANTE,
    Authorization::ROLE_FEMME_CHAMBRE,
    Authorization::ROLE_TECHNICIEN
]);

$hotelId = filter_var(
    $_GET['id'] ?? null,
    FILTER_VALIDATE_INT
);

if ($hotelId === false || $hotelId === null || $hotelId <= 0) {
    Response::error('Identifiant de l’hôtel invalide.', 400);
}

AuthorizationMiddleware::requireHotelAccess($user, $hotelId);

$controller = new HotelController();
$controller->details($hotelId);
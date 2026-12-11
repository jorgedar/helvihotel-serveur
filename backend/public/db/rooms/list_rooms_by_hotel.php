<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - ROOMS LIST BY HOTEL
|--------------------------------------------------------------------------
| Retourne les chambres d'un hôtel avec leur contexte d'occupation.
*/

require_once dirname(__DIR__, 3) . '/init.php';

use App\Controllers\RoomController;
use App\Core\Request;
use App\Core\Response;
use App\Core\Authorization;
use App\Middleware\AuthorizationMiddleware;

if (Request::getMethod() !== 'GET') {
    Response::error('Méthode HTTP non autorisée.', 405);
}

$user = AuthorizationMiddleware::requireAnyRole([
    Authorization::ROLE_ADMIN,
    Authorization::ROLE_GOUVERNANTE,
    Authorization::ROLE_FEMME_CHAMBRE,
    Authorization::ROLE_TECHNICIEN,
]);

$hotelId = filter_var(
    Request::getQueryParam('hotel_id'),
    FILTER_VALIDATE_INT
);

if ($hotelId === false || $hotelId <= 0) {
    Response::error(
        'Le paramètre hotel_id est obligatoire et doit être un entier positif.',
        400
    );
}

AuthorizationMiddleware::requireHotelAccess($user, $hotelId);

$controller = new RoomController();
$controller->listByHotel($hotelId);

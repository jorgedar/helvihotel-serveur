<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - ROOMS LIST BY HOTEL GROUPED BY BUILDING
|--------------------------------------------------------------------------
| Retourne les chambres organisées par bâtiment et par étage.
*/

require_once dirname(__DIR__, 3) . '/init.php';

use App\Controllers\RoomController;
use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthorizationMiddleware;
use App\Core\Authorization;

if (Request::getMethod() !== 'GET') {
    Response::error('Méthode HTTP non autorisée.', 405);
}

$user = AuthorizationMiddleware::requireAnyRole([
    Authorization::ROLE_ADMIN,
    Authorization::ROLE_GOUVERNANTE,
    Authorization::ROLE_FEMME_CHAMBRE,
    Authorization::ROLE_TECHNICIEN,
]);

$hotelId = Request::getQueryParam('id');

if ($hotelId === null || filter_var($hotelId, FILTER_VALIDATE_INT) === false || (int) $hotelId <= 0) {
    Response::error('Le paramètre hotel_id est obligatoire et doit être un entier positif.', 400);
}

$controller = new RoomController();
$controller->listByHotelGroupedByBuilding((int) $hotelId);

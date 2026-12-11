<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - ROOMS LIST BY BUILDING
|--------------------------------------------------------------------------
| Retourne les chambres d'un bâtiment.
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
    Authorization::ROLE_FEMME_DE_CHAMBRE,
    Authorization::ROLE_TECHNICIEN,
]);

$buildingId = Request::getQueryParam('building_id');

if ($buildingId === null || filter_var($buildingId, FILTER_VALIDATE_INT) === false || (int) $buildingId <= 0) {
    Response::error('Le paramètre building_id est obligatoire et doit être un entier positif.', 400);
}

$controller = new RoomController();
$controller->listByBuilding((int) $buildingId);

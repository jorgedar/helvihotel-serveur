<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - ROOMS LIST BY FLOOR
|--------------------------------------------------------------------------
| Retourne les chambres d'un étage.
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

$floorId = Request::getQueryParam('floor_id');

if ($floorId === null || filter_var($floorId, FILTER_VALIDATE_INT) === false || (int) $floorId <= 0) {
    Response::error('Le paramètre floor_id est obligatoire et doit être un entier positif.', 400);
}

$controller = new RoomController();
$controller->listByFloor((int) $floorId);

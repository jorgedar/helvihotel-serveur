<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/init.php';

use App\Core\Authorization;
use App\Core\Response;
use App\Core\Request;
use App\Middleware\AuthMiddleware;
use App\Middleware\AuthorizationMiddleware;
use App\Controllers\BuildingController;

if (Request::getMethod() !== 'GET') {
    Response::error('Méthode HTTP non autorisée.', 405);
}

$user = AuthMiddleware::requireAuthenticated();

$authorization = new AuthorizationMiddleware();
$authorization->requireAnyRole([
    Authorization::ROLE_ADMIN,
    Authorization::ROLE_GOUVERNANTE,
    Authorization::ROLE_FEMME_CHAMBRE,
    Authorization::ROLE_TECHNICIEN
]);

$buildingId = filter_var(
    Request::getQueryParam('id'),
    FILTER_VALIDATE_INT
);

if ($buildingId === false || $buildingId <= 0) {
    Response::error('Le paramètre id est obligatoire et doit être valide.', 400);
}

$controller = new BuildingController();

try {
    $hotelId = $controller->getHotelIdByBuilding($buildingId);

    $authorization->requireHotelAccess($user, $hotelId);

    $controller->details($buildingId);
} catch (\RuntimeException $e) {
    Response::error($e->getMessage(), 404);
}
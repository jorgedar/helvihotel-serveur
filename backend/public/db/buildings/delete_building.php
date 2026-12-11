<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/init.php';

use App\Core\Authorization;
use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Middleware\AuthorizationMiddleware;
use App\Controllers\BuildingController;

if (Request::getMethod() !== 'POST') {
    Response::error('Méthode HTTP non autorisée.', 405);
}

$user = AuthMiddleware::requireAuthenticated();

$authorization = new AuthorizationMiddleware();
$authorization->requireRole(Authorization::ROLE_ADMIN);

$data = Request::getJsonBody();

if (!isset($data['id']) || !is_int($data['id'])) {
    Response::error('Le champ id (entier) est obligatoire.', 400);
}

$controller = new BuildingController();

try {
    $hotelId = $controller->getHotelIdByBuilding($data['id']);

    $authorization->requireHotelAccess($user, $hotelId);

    $controller->delete($data['id']);
} catch (\RuntimeException $e) {
    Response::error($e->getMessage(), 404);
}
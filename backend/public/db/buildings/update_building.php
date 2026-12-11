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

if (
    !isset($data['id'], $data['name'])
    || !is_int($data['id'])
    || !is_string($data['name'])
) {
    Response::error(
        'Les champs id (entier) et name (texte) sont obligatoires.',
        400
    );
}

$controller = new BuildingController();

try {
    $hotelId = $controller->getHotelIdByBuilding($data['id']);

    $authorization->requireHotelAccess($user, $hotelId);

    $controller->update($data['id'], $data['name']);
} catch (\RuntimeException $e) {
    Response::error($e->getMessage(), 404);
}
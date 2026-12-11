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
    !isset($data['name'], $data['hotel_id'])
    || !is_string($data['name'])
    || !is_int($data['hotel_id'])
) {
    Response::error(
        'Les champs name (texte) et hotel_id (entier) sont obligatoires.',
        400
    );
}

$authorization->requireHotelAccess($user, $data['hotel_id']);

$controller = new BuildingController();
$controller->create($data['name'], $data['hotel_id']);
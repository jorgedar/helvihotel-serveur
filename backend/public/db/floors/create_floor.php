<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/init.php';

use App\Controllers\FloorController;
use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Middleware\AuthorizationMiddleware;
use App\Core\Authorization;

try {
    if (Request::getMethod() !== 'POST') {
        Response::error('Méthode non autorisée.', 405);
    }

    $user = AuthMiddleware::requireAuthenticated();

    AuthorizationMiddleware::requireRole(Authorization::ROLE_ADMIN);

    $data = Request::getJsonBody();

    if (
        !isset($data['floor'], $data['hotel_id'], $data['building_id'])
        || !is_string($data['floor'])
        || !is_numeric($data['hotel_id'])
        || !is_numeric($data['building_id'])
    ) {
        Response::error('Données manquantes ou invalides.', 400);
    }

    $hotelId = (int) $data['hotel_id'];
    $buildingId = (int) $data['building_id'];

    AuthorizationMiddleware::requireHotelAccess($user, $hotelId);

    (new FloorController())->create(
        $data['floor'],
        $hotelId,
        $buildingId
    );
} catch (Throwable $exception) {
    Response::error('Une erreur est survenue.', 500);
}
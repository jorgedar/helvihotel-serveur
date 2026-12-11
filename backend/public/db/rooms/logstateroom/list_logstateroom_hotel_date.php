<?php
declare(strict_types=1);

require_once __DIR__ . '/_log_state_room_controller.php';

use App\Core\Authorization;
use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Middleware\AuthorizationMiddleware;

if (Request::getMethod() !== 'POST') {
    Response::error('Méthode HTTP non autorisée.', 405);
}

$user = AuthMiddleware::requireAuthenticated();

$authorization = new AuthorizationMiddleware();
$authorization->requireAnyRole([
    Authorization::ROLE_ADMIN,
    Authorization::ROLE_GOUVERNANTE,
    Authorization::ROLE_FEMME_CHAMBRE,
    Authorization::ROLE_TECHNICIEN,
]);

$data = Request::getJsonBody();

$hotelId = filter_var(
    $data['hotel_id'] ?? null,
    FILTER_VALIDATE_INT
);

$date = $data['date'] ?? null;

if ($hotelId === false || $hotelId <= 0 || !is_string($date) || trim($date) === '') {
    Response::error('Identifiant hôtel ou date invalide.', 400);
}

$authorization->requireHotelAccess($user, (int) $hotelId);

$controller = getLogStateRoomController();
$controller->hotelHistory((int) $hotelId, $date);
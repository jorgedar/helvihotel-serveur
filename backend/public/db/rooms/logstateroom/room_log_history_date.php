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

$roomId = filter_var(
    $data['room_id'] ?? null,
    FILTER_VALIDATE_INT
);

$date = $data['date'] ?? null;

if ($roomId === false || $roomId <= 0 || !is_string($date) || trim($date) === '') {
    Response::error('Identifiant chambre ou date invalide.', 400);
}

$controller = getLogStateRoomController();

try {
    $hotelId = $controller->getHotelIdByRoom((int) $roomId);

    $authorization->requireHotelAccess($user, $hotelId);

    $controller->roomHistory((int) $roomId, $date);

} catch (RuntimeException $e) {
    Response::error($e->getMessage(), 404);
}
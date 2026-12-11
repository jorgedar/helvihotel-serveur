<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/init.php';

use App\Controllers\RoomController;
use App\Services\RoomService;
use App\Core\Request;
use App\Core\Response;
use App\Core\Authorization;
use App\Middleware\AuthorizationMiddleware;

// POST uniquement.
if (Request::getMethod() !== 'POST') {
    Response::error('Méthode HTTP non autorisée.', 405);
}

// Vérification du rôle.
$user = AuthorizationMiddleware::requireAnyRole([
    Authorization::ROLE_ADMIN,
    Authorization::ROLE_GOUVERNANTE,
    3,
]);

$data = Request::getJsonBody();

// Validation des données reçues.
foreach (['room_id', 'new_state_id'] as $field) {
    if (
        !isset($data[$field])
        || filter_var($data[$field], FILTER_VALIDATE_INT) === false
        || (int) $data[$field] <= 0
    ) {
        Response::error(
            "Le champ {$field} est obligatoire et doit être un entier positif.",
            400
        );
    }

    $data[$field] = (int) $data[$field];
}

// Vérification de l'existence de la chambre et de son hôtel.
$roomService = new RoomService();
$hotelId = $roomService->getHotelIdByRoomId($data['room_id']);

if ($hotelId === null) {
    Response::error('Chambre introuvable.', 404);
}

// Vérification des droits sur l'hôtel de cette chambre.
AuthorizationMiddleware::requireHotelAccess($user, $hotelId);

// Le worker_id provient exclusivement du compte authentifié.
$data['worker_id'] = (int) $user['worker_id'];

// Mise à jour et journalisation.
$controller = new RoomController();
$controller->updateStateRoom($data);
<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - UPDATE ROOM
|--------------------------------------------------------------------------
| Modifie les informations d'une chambre.
*/

require_once dirname(__DIR__, 3) . '/init.php';

use App\Controllers\RoomController;
use App\Core\Request;
use App\Core\Response;
use App\Core\Authorization;
use App\Middleware\AuthorizationMiddleware;

if (Request::getMethod() !== 'POST') {
    Response::error('Méthode HTTP non autorisée.', 405);
}

$user = AuthorizationMiddleware::requireRole(Authorization::ROLE_ADMIN);

$data = Request::getJsonBody();

$roomId = $data['room_id'] ?? null;

if (!is_numeric($roomId) || (int) $roomId <= 0) {
    Response::error('Le champ room_id est obligatoire et doit être un entier positif.', 400);
}

unset($data['room_id']);

$controller = new RoomController();
$controller->update((int) $roomId, $data);

<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - ROOM DETAILS
|--------------------------------------------------------------------------
| Retourne les détails d'une chambre, ses options, incidents,
| photos, commentaires et son contexte de réservation.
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
    Authorization::ROLE_FEMME_CHAMBRE,
    Authorization::ROLE_TECHNICIEN,
]);

$roomId = Request::getQueryParam('room_id');

if ($roomId === null || filter_var($roomId, FILTER_VALIDATE_INT) === false || (int) $roomId <= 0) {
    Response::error('Le paramètre room_id est obligatoire et doit être un entier positif.', 400);
}

$controller = new RoomController();
$controller->details((int) $roomId);

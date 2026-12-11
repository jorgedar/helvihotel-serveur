<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - CREATE ROOM
|--------------------------------------------------------------------------
| Crée une chambre dans un hôtel.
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

$controller = new RoomController();
$controller->create($data);

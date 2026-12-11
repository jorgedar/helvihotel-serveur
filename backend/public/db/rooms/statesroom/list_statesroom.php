<?php

declare(strict_types=1);

use App\Controllers\StateRoomController;
use App\Core\Authorization;
use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthorizationMiddleware;

require_once dirname(__DIR__, 4) . '/init.php';

if (Request::getMethod() !== 'GET') {
    Response::error('Méthode HTTP non autorisée.', 405);
}

AuthorizationMiddleware::requireAnyRole([
    Authorization::ROLE_ADMIN,
    Authorization::ROLE_GOUVERNANTE,
    Authorization::ROLE_FEMME_CHAMBRE,
    Authorization::ROLE_TECHNICIEN,
]);

$controller = new StateRoomController();
$controller->list();
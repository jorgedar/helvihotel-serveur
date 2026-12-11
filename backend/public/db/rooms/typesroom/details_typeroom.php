<?php

declare(strict_types=1);

use App\Controllers\TypeRoomController;
use App\Core\Authorization;
use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthorizationMiddleware;

require_once dirname(__DIR__, 4) . '/init.php';

if (Request::getMethod() !== 'GET') {
    Response::error('Méthode HTTP non autorisée.', 405);
}

AuthorizationMiddleware::requireRole(
    Authorization::ROLE_ADMIN
);

$id = Request::getQueryParam('id');

if (
    $id === null
    || !ctype_digit($id)
    || (int) $id <= 0
) {
    Response::error(
        'Identifiant de type de chambre invalide ou manquant.',
        400
    );
}

$controller = new TypeRoomController();
$controller->details((int) $id);
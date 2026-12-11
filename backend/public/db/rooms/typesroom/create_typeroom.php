<?php

declare(strict_types=1);

use App\Controllers\TypeRoomController;
use App\Core\Authorization;
use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthorizationMiddleware;

require_once dirname(__DIR__, 4) . '/init.php';

if (Request::getMethod() !== 'POST') {
    Response::error('Méthode HTTP non autorisée.', 405);
}

AuthorizationMiddleware::requireRole(
    Authorization::ROLE_ADMIN
);

$data = Request::getJsonBody();

if (
    !isset($data['name'])
    || !is_string($data['name'])
) {
    Response::error(
        'Le nom du type de chambre est obligatoire.',
        422
    );
}

$controller = new TypeRoomController();
$controller->create($data['name']);
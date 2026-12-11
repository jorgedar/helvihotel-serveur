<?php

declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/init.php';

use App\Core\Request;
use App\Core\Response;
use App\Core\Authorization;
use App\Middleware\AuthMiddleware;
use App\Controllers\HotelController;

if (Request::getMethod() !== 'POST') {
    Response::error('Méthode HTTP non autorisée.', 405);
}

$user = AuthMiddleware::requireAuthenticated();

Authorization::requireRole($user, Authorization::ROLE_ADMIN);

$data = Request::getJsonBody();

$controller = new HotelController();
$controller->create($user, $data);
<?php

declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/init.php';

use App\Core\Request;
use App\Core\Response;
use App\Core\Authorization;
use App\Middleware\AuthMiddleware;
use App\Controllers\HotelController;

// Vérification de la méthode HTTP.
if (Request::getMethod() !== 'GET') {
    Response::error('Méthode HTTP non autorisée.', 405);
}

// Authentification.
$user = AuthMiddleware::requireAuthenticated();

// Seul l'Admin peut accéder au domaine Hotels.
Authorization::requireRole($user, Authorization::ROLE_ADMIN);

// Récupération des hôtels de l'entreprise de l'Admin.
$controller = new HotelController();
$controller->list($user);

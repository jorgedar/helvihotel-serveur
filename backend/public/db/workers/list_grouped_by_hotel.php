<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - WORKERS LIST GROUPED BY HOTEL
|--------------------------------------------------------------------------
| Retourne les travailleurs de l'entreprise regroupés par hôtel.
| Endpoint réservé au rôle Admin.
*/

require_once dirname(__DIR__, 3) . '/init.php';

use App\Controllers\WorkerController;
use App\Core\Request;
use App\Core\Response;
use App\Core\Authorization;
use App\Middleware\AuthorizationMiddleware;

// Vérifie la méthode HTTP.
if (Request::getMethod() !== 'GET') {
    Response::error('Méthode HTTP non autorisée.', 405);
}

// Vérifie que l'utilisateur est Admin.
$user = AuthorizationMiddleware::requireRole(Authorization::ROLE_ADMIN);

// Récupère les travailleurs regroupés par hôtel.
$controller = new WorkerController();
$controller->listGroupedByHotel($user);

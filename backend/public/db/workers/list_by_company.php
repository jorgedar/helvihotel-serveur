<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - WORKERS LIST BY COMPANY
|--------------------------------------------------------------------------
| Retourne les travailleurs regroupés par entreprise.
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

// Récupère les travailleurs regroupés par entreprise.
$controller = new WorkerController();
$controller->listByCompany($user);

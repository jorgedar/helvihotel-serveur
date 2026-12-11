<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - WORKER CREATE
|--------------------------------------------------------------------------
| Crée un travailleur et son compte utilisateur associé.
| Endpoint réservé au rôle Admin.
*/

require_once dirname(__DIR__, 3) . '/init.php';

use App\Controllers\WorkerController;
use App\Core\Request;
use App\Core\Response;
use App\Core\Authorization;
use App\Middleware\AuthorizationMiddleware;

// Vérifie la méthode HTTP.
if (Request::getMethod() !== 'POST') {
    Response::error('Méthode HTTP non autorisée.', 405);
}

// Vérifie que l'utilisateur est Admin.
$user = AuthorizationMiddleware::requireRole(Authorization::ROLE_ADMIN);

// Récupère les données du travailleur.
$data = Request::getJsonBody();

// Crée le travailleur.
$controller = new WorkerController();
$controller->create($user, $data);

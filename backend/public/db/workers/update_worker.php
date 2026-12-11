<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - WORKER UPDATE
|--------------------------------------------------------------------------
| Modifie les informations professionnelles d'un travailleur.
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

// Récupère les données JSON.
$data = Request::getJsonBody();

// Récupère et valide l'identifiant du travailleur.
$workerId = filter_var(
    $data['worker_id'] ?? null,
    FILTER_VALIDATE_INT
);

if ($workerId === false || $workerId === null || $workerId <= 0) {
    Response::error('Identifiant travailleur invalide ou manquant.', 400);
}

// Retire l'identifiant des données à modifier.
unset($data['worker_id']);

// Modifie le travailleur.
$controller = new WorkerController();
$controller->update($user, $workerId, $data);

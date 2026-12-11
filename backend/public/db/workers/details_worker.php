<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - WORKER DETAILS
|--------------------------------------------------------------------------
| Retourne les détails d'un travailleur.
| Accessible à l'Admin et à la Gouvernante selon leur périmètre.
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

// Vérifie que l'utilisateur est Admin ou Gouvernante.
$user = AuthorizationMiddleware::requireAnyRole([
    Authorization::ROLE_ADMIN,
    Authorization::ROLE_GOUVERNANTE,
]);

// Récupère et valide l'identifiant du travailleur.
$workerId = filter_var(
    Request::getQueryParam('worker_id'),
    FILTER_VALIDATE_INT
);

if ($workerId === false || $workerId === null || $workerId <= 0) {
    Response::error('Identifiant travailleur invalide ou manquant.', 400);
}

// Consulte les détails du travailleur.
$controller = new WorkerController();
$controller->details($user, $workerId);

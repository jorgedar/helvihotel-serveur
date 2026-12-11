<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - PASSWORD UPDATE
|--------------------------------------------------------------------------
| Modifie le mot de passe du compte associé à un employé.
| Endpoint réservé au rôle Admin.
*/

require_once dirname(__DIR__, 3) . '/init.php';

use App\Controllers\UserController;
use App\Core\Request;
use App\Core\Response;
use App\Core\Authorization;
use App\Middleware\AuthorizationMiddleware;

if (Request::getMethod() !== 'POST') {
    Response::error('Méthode HTTP non autorisée.', 405);
}

$user = AuthorizationMiddleware::requireRole(
    Authorization::ROLE_ADMIN
);

$data = Request::getJsonBody();

$workerId = filter_var(
    $data['worker_id'] ?? null,
    FILTER_VALIDATE_INT
);

$currentPassword = $data['currentPassword'] ?? null;
$newPassword = $data['newPassword'] ?? null;

if ($workerId === false || $workerId === null || $workerId <= 0) {
    Response::error('Identifiant employé invalide ou manquant.', 400);
}

if ($currentPassword !== null && !is_string($currentPassword)) {
    Response::error('Mot de passe actuel invalide.', 400);
}

if (!is_string($newPassword) || $newPassword === '') {
    Response::error('Nouveau mot de passe manquant ou invalide.', 400);
}

$controller = new UserController();

$controller->updatePassword(
    $user,
    (int) $workerId,
    $currentPassword,
    $newPassword
);
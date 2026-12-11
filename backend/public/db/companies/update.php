<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - COMPANY UPDATE
|--------------------------------------------------------------------------
| Endpoint HTTP de modification des informations de l'entreprise.
| Réservé au rôle Admin et limité à son entreprise.
*/

require_once dirname(__DIR__, 3) . '/init.php';

use App\Controllers\CompanyController;
use App\Core\Authorization;
use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthorizationMiddleware;

if (Request::getMethod() !== 'PUT') {
    Response::error(
        'Méthode HTTP non autorisée.',
        405
    );
}

// Vérifie l'authentification et le rôle Admin.
$user = AuthorizationMiddleware::requireRole(
    Authorization::ROLE_ADMIN
);

// Récupère les données JSON de la requête.
$data = Request::getJsonBody();

// Modifie uniquement l'entreprise de l'Admin connecté.
$controller = new CompanyController();

$controller->updateMe($user, $data);

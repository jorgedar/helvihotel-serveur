<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - COMPANY ME
|--------------------------------------------------------------------------
| Endpoint HTTP de consultation de l'entreprise de l'utilisateur connecté.
| Réservé au rôle Admin et limité à son entreprise.
*/

require_once dirname(__DIR__, 3) . '/init.php';

use App\Controllers\CompanyController;
use App\Core\Authorization;
use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthorizationMiddleware;

if (Request::getMethod() !== 'GET') {
    Response::error(
        'Méthode HTTP non autorisée.',
        405
    );
}

// Vérifie l'authentification et le rôle Admin.
$user = AuthorizationMiddleware::requireRole(
    Authorization::ROLE_ADMIN
);

// Récupère les informations de l'entreprise de l'Admin.
$controller = new CompanyController();

$controller->me($user);

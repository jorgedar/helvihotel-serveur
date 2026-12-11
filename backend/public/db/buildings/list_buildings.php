<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/init.php';

use App\Core\Authorization;
use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Middleware\AuthorizationMiddleware;
use App\Controllers\BuildingController;

if (\App\Core\Request::getMethod() !== 'GET') {
    Response::error('Méthode HTTP non autorisée.', 405);
}

$user = AuthMiddleware::requireAuthenticated();

$authorization = new AuthorizationMiddleware();
$authorization->requireRole(Authorization::ROLE_ADMIN);

$companyId = (int) ($user['company_id'] ?? 0);

if ($companyId <= 0) {
    Response::error('Entreprise de l’utilisateur introuvable.', 403);
}

$authorization->requireCompanyAccess($user, $companyId);

$controller = new BuildingController();
$controller->getAllByCompany($companyId);
<?php
declare(strict_types=1);

require_once __DIR__ . '/_log_state_incident_controller.php';

use App\Core\Authorization;
use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Middleware\AuthorizationMiddleware;

if (Request::getMethod() !== 'GET') {
    Response::error('Méthode HTTP non autorisée.', 405);
}

AuthMiddleware::requireAuthenticated();

$authorization = new AuthorizationMiddleware();
$authorization->requireAnyRole([
    Authorization::ROLE_ADMIN,
    Authorization::ROLE_GOUVERNANTE,
    Authorization::ROLE_FEMME_CHAMBRE,
    Authorization::ROLE_TECHNICIEN,
]);

$incidentId = filter_var(
    Request::getQueryParam('id'),
    FILTER_VALIDATE_INT
);

if ($incidentId === false || $incidentId <= 0) {
    Response::error('Identifiant incident invalide.', 400);
}

getLogStateIncidentController()->incidentLogHistory((int) $incidentId);

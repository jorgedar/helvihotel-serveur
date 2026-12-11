<?php

require_once __DIR__ . '/_incident_controller.php';

use App\Core\Request;
use App\Core\Response;

if (Request::getMethod() !== 'GET') {
    Response::error('Méthode non autorisée.', 405);
}

$incidentId = filter_var(
    Request::getQueryParam('id')
        ?? Request::getQueryParam('incident_id'),
    FILTER_VALIDATE_INT
);

if (!$incidentId || $incidentId <= 0) {
    Response::error('Identifiant d’incident invalide.', 400);
}

getIncidentController()->details((int) $incidentId);
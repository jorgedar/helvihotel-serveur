<?php

require_once __DIR__ . '/_incident_controller.php';

use App\Core\Request;
use App\Core\Response;

if (Request::getMethod() !== 'GET') {
    Response::error('Méthode non autorisée.', 405);
}

$floorId = filter_var(
    Request::getQueryParam('floor_id')
        ?? Request::getQueryParam('id'),
    FILTER_VALIDATE_INT
);

if (!$floorId || $floorId <= 0) {
    Response::error('Identifiant d’étage invalide.', 400);
}

getIncidentController()->listByFloor((int) $floorId);
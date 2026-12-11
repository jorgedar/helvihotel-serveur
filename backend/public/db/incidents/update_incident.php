<?php

require_once __DIR__ . '/_incident_controller.php';

use App\Core\Request;
use App\Core\Response;

if (Request::getMethod() !== 'POST') {
    Response::error('Méthode non autorisée.', 405);
}

$data = Request::getJsonBody();

$incidentId = filter_var(
    $data['id'] ?? $data['incident_id'] ?? null,
    FILTER_VALIDATE_INT
);

if (!$incidentId || $incidentId <= 0) {
    Response::error('Identifiant d’incident invalide.', 400);
}

getIncidentController()->updateRoomAndAssignment((int) $incidentId, $data);
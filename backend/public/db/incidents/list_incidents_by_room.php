<?php

require_once __DIR__ . '/_incident_controller.php';

use App\Core\Request;
use App\Core\Response;

if (Request::getMethod() !== 'GET') {
    Response::error('Méthode non autorisée.', 405);
}

$roomId = filter_var(
    Request::getQueryParam('room_id')
        ?? Request::getQueryParam('id'),
    FILTER_VALIDATE_INT
);

if (!$roomId || $roomId <= 0) {
    Response::error('Identifiant de chambre invalide.', 400);
}

getIncidentController()->listByRoom((int) $roomId);
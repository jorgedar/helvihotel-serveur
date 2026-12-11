<?php
require_once __DIR__ . '/_log_state_incident_controller.php';

use App\Core\Request;
use App\Core\Response;

if (Request::getMethod() !== 'POST') {
    Response::error('Méthode non autorisée.', 405);
}

$data = Request::getJsonBody();

if (
    !isset($data['room_id'], $data['date'])
    || $data['room_id'] === ''
    || $data['date'] === ''
) {
    Response::error('Chambre et date obligatoires.', 400);
}

getLogStateIncidentController()->listLogstateIncidentRoomDate($data);

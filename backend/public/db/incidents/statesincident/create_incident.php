<?php
require_once __DIR__ . '/_state_incident_controller.php';

use App\Core\Request;
use App\Core\Response;

if (Request::getMethod() !== 'POST') {
    Response::error('Méthode non autorisée.', 405);
}

getStateIncidentController()->create(Request::getJsonBody());
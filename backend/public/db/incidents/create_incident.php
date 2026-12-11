<?php

require_once __DIR__ . '/_incident_controller.php';

use App\Core\Request;
use App\Core\Response;

if (Request::getMethod() !== 'POST') {
    Response::error('Méthode non autorisée.', 405);
}

$data = Request::getJsonBody();

getIncidentController()->create($data);
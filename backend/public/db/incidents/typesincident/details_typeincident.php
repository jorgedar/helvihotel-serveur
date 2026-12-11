<?php
require_once __DIR__ . '/_type_incident_controller.php';

use App\Core\Request;
use App\Core\Response;

if (Request::getMethod() !== 'GET') {
    Response::error('Méthode non autorisée.', 405);
}

$id = Request::getQueryParam('id');

if ($id === null) {
    Response::error('Identifiant manquant.', 400);
}

getTypeIncidentController()->details((int) $id);
<?php

require_once __DIR__ . '/_incident_controller.php';

use App\Core\Request;
use App\Core\Response;

if (Request::getMethod() !== 'GET') {
    Response::error('Méthode non autorisée.', 405);
}

$workerId = filter_var(
    Request::getQueryParam('worker_id')
        ?? Request::getQueryParam('id'),
    FILTER_VALIDATE_INT
);

if (!$workerId || $workerId <= 0) {
    Response::error('Identifiant d’employé invalide.', 400);
}

getIncidentController()->listByWorker((int) $workerId);
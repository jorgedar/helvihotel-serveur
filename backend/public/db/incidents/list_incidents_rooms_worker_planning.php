<?php

require_once __DIR__ . '/_incident_controller.php';

use App\Core\Request;
use App\Core\Response;

if (Request::getMethod() !== 'GET') {
    Response::error('Méthode non autorisée.', 405);
}

$hotelId = filter_var(
    Request::getQueryParam('hotel_id'),
    FILTER_VALIDATE_INT
);

$workerId = filter_var(
    Request::getQueryParam('worker_id'),
    FILTER_VALIDATE_INT
);

$date = Request::getQueryParam('date');

if (!$hotelId || $hotelId <= 0) {
    Response::error('Identifiant d’hôtel invalide.', 400);
}

if (!$workerId || $workerId <= 0) {
    Response::error('Identifiant d’employé invalide.', 400);
}

if ($date === null || $date === '') {
    Response::error('La date du planning est obligatoire.', 400);
}

getIncidentController()->listRoomsWorkerPlanning(
    (int) $hotelId,
    (int) $workerId,
    $date
);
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

if (!$hotelId || $hotelId <= 0) {
    Response::error('Identifiant d’hôtel invalide.', 400);
}

getIncidentController()->listTechnicianInProgress((int) $hotelId);
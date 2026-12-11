<?php
require_once __DIR__ . '/_photo_incident_controller.php';

use App\Core\Request;
use App\Core\Response;

if (Request::getMethod() !== 'POST') {
    Response::error('Méthode non autorisée.', 405);
}

$data = Request::getJsonBody();

$photoId = filter_var(
    $data['photo_id'] ?? null,
    FILTER_VALIDATE_INT
);

if ($photoId === false || $photoId <= 0) {
    Response::error("Identifiant de la photo manquant ou invalide.", 400);
}

getPhotoIncidentController()->delete($photoId);
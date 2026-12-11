<?php
require_once __DIR__ . '/_photo_incident_controller.php';

use App\Core\Response;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Response::error('Méthode non autorisée.', 405);
}

$incidentId = filter_var(
    $_POST['incident_id'] ?? null,
    FILTER_VALIDATE_INT
);

if ($incidentId === false || $incidentId <= 0) {
    Response::error("Identifiant de l'incident manquant ou invalide.", 400);
}

if (!isset($_FILES['photos'])) {
    Response::error("Aucune photo reçue.", 400);
}

getPhotoIncidentController()->upload(
    $incidentId,
    $_FILES['photos']
);
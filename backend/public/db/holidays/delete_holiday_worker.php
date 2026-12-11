<?php

use App\Core\Request;
use App\Core\Response;

require_once __DIR__ . '/_holiday_controller.php';

if (Request::getMethod() !== 'POST') {
    Response::error('Méthode HTTP non autorisée.', 405);
}

$data = Request::getJsonBody();

$holidayId = filter_var(
    $data['holiday_id'] ?? null,
    FILTER_VALIDATE_INT
);

if ($holidayId === false || $holidayId <= 0) {
    Response::error('Identifiant absence invalide.', 400);
}

$holidayController->delete($user, $holidayId);
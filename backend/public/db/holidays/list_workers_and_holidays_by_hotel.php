<?php

use App\Core\Request;
use App\Core\Response;

require_once __DIR__ . '/_holiday_controller.php';

if (Request::getMethod() !== 'GET') {
    Response::error('Méthode HTTP non autorisée.', 405);
}

$hotelId = filter_var(
    Request::getQueryParam('id'),
    FILTER_VALIDATE_INT
);

if ($hotelId === false || $hotelId <= 0) {
    Response::error('Identifiant hôtel invalide.', 400);
}

$holidayController->listWorkersAndHolidaysByHotel($user, $hotelId);
<?php

declare(strict_types=1);

use App\Core\Request;
use App\Core\Response;

require_once __DIR__ . '/_planning_controller.php';

if (Request::getMethod() !== 'GET') {
    Response::error('Méthode non autorisée.', 405);
}

$hotelId = (int) Request::getQueryParam('hotel_id');
$date = (string) Request::getQueryParam('date');

$data = $planningController->getPlanningDayHotelGroupedByBuilding(
    $planningUser,
    $hotelId,
    $date
);

Response::success('Planning regroupé par bâtiment récupéré.', $data);
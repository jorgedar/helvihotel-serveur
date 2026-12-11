<?php

declare(strict_types=1);

use App\Core\Request;
use App\Core\Response;

require_once __DIR__ . '/_planning_controller.php';

if (Request::getMethod() !== 'GET') {
    Response::error('Méthode non autorisée.', 405);
}

// V1 utilise le paramètre GET "id" pour identifier l'hôtel.
$hotelId = (int) Request::getQueryParam('id');

$data = $planningController->listWorkersDayPlanningHotel(
    $planningUser,
    $hotelId
);

Response::success('Employés du planning récupérés.', $data);
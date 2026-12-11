<?php

declare(strict_types=1);

use App\Core\Request;
use App\Core\Response;

require_once __DIR__ . '/_planning_controller.php';

if (Request::getMethod() !== 'POST') {
    Response::error('Méthode non autorisée.', 405);
}

$data = $planningController->createOrRefreshPlanningHotel(
    $planningUser,
    Request::getJsonBody()
);

Response::success('Planning créé ou actualisé.', $data);
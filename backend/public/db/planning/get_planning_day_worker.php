<?php

declare(strict_types=1);

use App\Core\Request;
use App\Core\Response;

require_once __DIR__ . '/_planning_controller.php';

if (Request::getMethod() !== 'GET') {
    Response::error('Méthode non autorisée.', 405);
}

$workerId = (int) Request::getQueryParam('worker_id');
$date = (string) Request::getQueryParam('date');

$data = $planningController->getPlanningDayWorker(
    $planningUser,
    $workerId,
    $date
);

Response::success('Planning de l’employé récupéré.', $data);
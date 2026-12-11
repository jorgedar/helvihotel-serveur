<?php

declare(strict_types=1);

use App\Core\Request;
use App\Core\Response;

require_once __DIR__ . '/_planning_controller.php';

if (Request::getMethod() !== 'POST') {
    Response::error('Méthode non autorisée.', 405);
}

$body = Request::getJsonBody();

$workerId = isset($body['worker_id']) && is_numeric($body['worker_id'])
    ? (int) $body['worker_id']
    : 0;

$date = isset($body['date']) && is_string($body['date'])
    ? $body['date']
    : '';

$data = $planningController->listRoomsWorkerPlanning(
    $planningUser,
    $workerId,
    $date
);

Response::success('Chambres de l’employé récupérées.', $data);
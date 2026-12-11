<?php

use App\Core\Request;
use App\Core\Response;

require_once __DIR__ . '/_holiday_controller.php';

if (Request::getMethod() !== 'GET') {
    Response::error('Méthode HTTP non autorisée.', 405);
}

$workerId = filter_var(
    Request::getQueryParam('id'),
    FILTER_VALIDATE_INT
);

if ($workerId === false || $workerId <= 0) {
    Response::error('Identifiant employé invalide.', 400);
}

$holidayController->listByWorker($user, $workerId);
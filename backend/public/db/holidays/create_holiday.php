<?php

use App\Core\Request;
use App\Core\Response;

require_once __DIR__ . '/_holiday_controller.php';

if (Request::getMethod() !== 'POST') {
    Response::error('Méthode HTTP non autorisée.', 405);
}

$data = Request::getJsonBody();

$holidayController->create($user, $data);
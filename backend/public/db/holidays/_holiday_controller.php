<?php

use App\Core\Database;
use App\Controllers\HolidayController;
use App\Middleware\AuthMiddleware;
use App\Repositories\HolidayRepository;
use App\Services\HolidayService;

require_once dirname(__DIR__, 3) . '/init.php';

$user = AuthMiddleware::requireAuthenticated();

$pdo = Database::getConnection();

$holidayRepository = new HolidayRepository($pdo);
$holidayService = new HolidayService($holidayRepository);
$holidayController = new HolidayController($holidayService);
<?php

declare(strict_types=1);

use App\Controllers\PlanningController;
use App\Middleware\AuthMiddleware;

require_once dirname(__DIR__, 3) . '/init.php';

$planningUser = (new AuthMiddleware())->requireAuthenticated();
$planningController = new PlanningController();
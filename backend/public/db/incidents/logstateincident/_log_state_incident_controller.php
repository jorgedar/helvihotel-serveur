<?php
declare(strict_types=1);

require_once dirname(__DIR__, 4) . '/init.php';

use App\Core\Database;
use App\Controllers\LogStateIncidentController;
use App\Repositories\IncidentRepository;
use App\Repositories\LogStateIncidentRepository;
use App\Services\LogStateIncidentService;

function getLogStateIncidentController(): LogStateIncidentController
{
    $pdo = Database::getConnection();

    $logRepository = new LogStateIncidentRepository($pdo);
    $incidentRepository = new IncidentRepository($pdo);

    $service = new LogStateIncidentService($logRepository);

    return new LogStateIncidentController(
        $service,
        $incidentRepository
    );
}

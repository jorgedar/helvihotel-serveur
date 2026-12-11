<?php

/**
 * Initialise le Controller et les dépendances du domaine Incidents.
 */

use App\Controllers\IncidentController;
use App\Core\Database;
use App\Repositories\IncidentRepository;
use App\Services\IncidentService;

require_once dirname(__DIR__, 3) . '/init.php';

function getIncidentController(): IncidentController
{
    $pdo = Database::getConnection();

    $repository = new IncidentRepository($pdo);
    $service = new IncidentService($repository);

    return new IncidentController($service, $repository);
}

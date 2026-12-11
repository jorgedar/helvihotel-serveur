<?php
/**
 * Initialise le contrôleur partagé des états d'incidents.
 */
use App\Controllers\StateIncidentController;
use App\Core\Database;
use App\Repositories\StateIncidentRepository;
use App\Services\StateIncidentService;

require_once dirname(__DIR__, 4) . '/init.php';

function getStateIncidentController(): StateIncidentController
{
    $pdo = Database::getConnection();

    $repository = new StateIncidentRepository($pdo);
    $service = new StateIncidentService($repository);

    return new StateIncidentController($service);
}
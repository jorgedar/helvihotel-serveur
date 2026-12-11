<?php
/**
 * Initialise le contrôleur partagé des types d'incidents.
 */
use App\Controllers\TypeIncidentController;
use App\Core\Database;
use App\Repositories\TypeIncidentRepository;
use App\Services\TypeIncidentService;

require_once dirname(__DIR__, 4) . '/init.php';

function getTypeIncidentController(): TypeIncidentController
{
    $pdo = Database::getConnection();

    $repository = new TypeIncidentRepository($pdo);
    $service = new TypeIncidentService($repository);

    return new TypeIncidentController($service);
}
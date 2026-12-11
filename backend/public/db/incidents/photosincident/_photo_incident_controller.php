<?php
/**
 * Initialise le contrôleur partagé des photos d'incidents.
 */
use App\Controllers\PhotoIncidentController;
use App\Core\Database;
use App\Repositories\IncidentRepository;
use App\Repositories\PhotoIncidentRepository;
use App\Services\PhotoIncidentService;

require_once dirname(__DIR__, 4) . '/init.php';

function getPhotoIncidentController(): PhotoIncidentController
{
    $pdo = Database::getConnection();

    $incidentRepository = new IncidentRepository($pdo);
    $photoRepository = new PhotoIncidentRepository($pdo);
    $service = new PhotoIncidentService($photoRepository);

    return new PhotoIncidentController(
        $service,
        $incidentRepository
    );
}
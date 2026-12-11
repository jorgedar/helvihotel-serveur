<?php 

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - LIST WORKERS
|--------------------------------------------------------------------------
| Retourne la liste des travailleurs de l'entreprise de l'Admin connecté.
*/

use App\Controllers\WorkerController;
use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthorizationMiddleware;

require_once dirname(__DIR__, 3) . '/init.php';

// Vérifie la méthode HTTP.
if (Request::getMethod() !== 'GET') {
    Response::error('Méthode HTTP non autorisée.', 405);
}

// Vérifie que l'utilisateur est Admin.
$user = AuthorizationMiddleware::requireRole(Authorization::ROLE_ADMIN);

//Exécute la consulation 
$controller =  new WorkerController();
$controller->list($user);
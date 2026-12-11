<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - TYPES WORKER LIST
|--------------------------------------------------------------------------
| Retourne la liste des types de travailleurs.
| Accessible à tous les utilisateurs authentifiés.
*/

require_once dirname(__DIR__, 4) . '/init.php';

use App\Controllers\TypeWorkerController;
use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;

// Vérifie la méthode HTTP.
if (Request::getMethod() !== 'GET') {
    Response::error('Méthode HTTP non autorisée.', 405);
}

// Vérifie que l'utilisateur est authentifié.
AuthMiddleware::requireAuthenticated();

// Récupère les types de travailleurs.
$controller = new TypeWorkerController();
$controller->list();

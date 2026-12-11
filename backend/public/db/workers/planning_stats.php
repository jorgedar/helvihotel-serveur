<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - WORKERS PLANNING STATS
|--------------------------------------------------------------------------
| Retourne les statistiques de planning des femmes de chambre
| pour un hôtel et une date donnés.
*/

require_once dirname(__DIR__, 3) . '/init.php';

use App\Controllers\WorkerController;
use App\Core\Request;
use App\Core\Response;
use App\Core\Authorization;
use App\Middleware\AuthorizationMiddleware;

// Vérifie la méthode HTTP.
if (Request::getMethod() !== 'POST') {
    Response::error('Méthode HTTP non autorisée.', 405);
}

// Vérifie le rôle de l'utilisateur.
$user = AuthorizationMiddleware::requireAnyRole([
    Authorization::ROLE_ADMIN,
    Authorization::ROLE_GOUVERNANTE,
]);

// Récupère les données JSON.
$data = Request::getJsonBody();

// Valide l'identifiant de l'hôtel.
$hotelId = filter_var(
    $data['hotel_id'] ?? null,
    FILTER_VALIDATE_INT
);

if ($hotelId === false || $hotelId === null || $hotelId <= 0) {
    Response::error('Identifiant hôtel invalide ou manquant.', 400);
}

// Valide la date.
$date = $data['date'] ?? null;

$dateObject = is_string($date)
    ? DateTimeImmutable::createFromFormat('!Y-m-d', $date)
    : false;

if (
    $dateObject === false
    || $dateObject->format('Y-m-d') !== $date
) {
    Response::error('Date invalide. Format attendu : YYYY-MM-DD.', 400);
}

// Vérifie le périmètre d'accès à l'hôtel.
AuthorizationMiddleware::requireHotelAccess($user, $hotelId);

// Récupère les statistiques.
$controller = new WorkerController();
$controller->planningStats($user, $hotelId, $date);

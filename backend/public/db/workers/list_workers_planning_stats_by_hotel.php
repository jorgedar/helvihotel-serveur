<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - WORKERS PLANNING STATS BY HOTEL
|--------------------------------------------------------------------------
| Retourne les statistiques du planning des femmes de chambre
| pour un hôtel et une date donnés.
| Accès réservé à l'Admin et à la Gouvernante de l'hôtel.
*/

require_once dirname(__DIR__, 3) . '/init.php';

use App\Controllers\WorkerController;
use App\Core\Request;
use App\Core\Response;
use App\Core\Authorization;
use App\Middleware\AuthorizationMiddleware;

// Vérifier la méthode HTTP.
if (Request::getMethod() !== 'GET') {
    Response::error('Méthode HTTP non autorisée.', 405);
}

// Vérifier le rôle de l'utilisateur.
$user = AuthorizationMiddleware::requireAnyRole([
    Authorization::ROLE_ADMIN,
    Authorization::ROLE_GOUVERNANTE
]);

// Récupérer et valider l'identifiant de l'hôtel.
$hotelId = filter_var(
    Request::getQueryParam('hotel_id'),
    FILTER_VALIDATE_INT
);

if ($hotelId === false || $hotelId === null || $hotelId <= 0) {
    Response::error('Identifiant hôtel invalide ou manquant.', 400);
}

// Récupérer et valider la date.
$date = (string) Request::getQueryParam('date');

if (
    $date === '' ||
    !DateTimeImmutable::createFromFormat('!Y-m-d', $date) ||
    DateTimeImmutable::createFromFormat('!Y-m-d', $date)->format('Y-m-d') !== $date
) {
    Response::error('Date invalide. Format attendu : YYYY-MM-DD.', 400);
}

// Vérifier que l'utilisateur peut accéder à cet hôtel.
AuthorizationMiddleware::requireHotelAccess($user, $hotelId);

// Récupérer les statistiques.
$controller = new WorkerController();
$controller->planningStats($user, $hotelId, $date);
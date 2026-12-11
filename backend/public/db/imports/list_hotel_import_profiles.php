<?php

/**
 * Liste les profils d'import associés à un hôtel.
 */

require_once dirname(__DIR__, 3) . '/init.php';

use App\Controllers\ImportController;
use App\Core\Authorization;
use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthorizationMiddleware;

if (Request::getMethod() !== 'GET') {
    Response::error('Méthode HTTP non autorisée.', 405);
}

$user = AuthorizationMiddleware::requireAnyRole([
    Authorization::ROLE_ADMIN,
    Authorization::ROLE_GOUVERNANTE,
]);

$hotelId = filter_var(
    Request::getQueryParam('hotel_id'),
    FILTER_VALIDATE_INT
);

if ($hotelId === false || $hotelId <= 0) {
    Response::error('Identifiant hôtel invalide.', 400);
}

AuthorizationMiddleware::requireHotelAccess($user, $hotelId);

try {
    $controller = new ImportController();

    $profiles = $controller->listHotelImportProfiles($hotelId);

    Response::success('Profils d’import récupérés.', [
        'profiles' => $profiles,
    ]);
} catch (Throwable $exception) {
    Response::error('Erreur lors de la récupération des profils d’import.', 500);
}
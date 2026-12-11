<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/init.php';

use App\Controllers\FloorController;
use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Middleware\AuthorizationMiddleware;
use App\Core\Authorization;

try {
    if (Request::getMethod() !== 'GET') {
        Response::error('Méthode non autorisée.', 405);
    }

    $user = AuthMiddleware::requireAuthenticated();

    AuthorizationMiddleware::requireAnyRole([
        Authorization::ROLE_ADMIN,
        Authorization::ROLE_GOUVERNANTE,
        Authorization::ROLE_FEMME_CHAMBRE,
        Authorization::ROLE_TECHNICIEN,
    ]);

    $hotelId = filter_var(
        Request::getQueryParam('id'),
        FILTER_VALIDATE_INT
    );

    if (!$hotelId || $hotelId <= 0) {
        Response::error('Identifiant hôtel invalide.', 400);
    }

    AuthorizationMiddleware::requireHotelAccess($user, $hotelId);

    (new FloorController())->listByHotel($hotelId);
} catch (Throwable $exception) {
    Response::error('Une erreur est survenue.', 500);
}
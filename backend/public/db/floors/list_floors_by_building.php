<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/init.php';

use App\Controllers\FloorController;
use App\Core\Database;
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

    $buildingId = filter_var(
        Request::getQueryParam('id'),
        FILTER_VALIDATE_INT
    );

    if (!$buildingId || $buildingId <= 0) {
        Response::error('Identifiant bâtiment invalide.', 400);
    }

    $stmt = Database::getConnection()->prepare("
        SELECT hotel_id
        FROM buildings
        WHERE id = :id
        LIMIT 1
    ");
    $stmt->execute(['id' => $buildingId]);

    $hotelId = $stmt->fetchColumn();

    if ($hotelId === false) {
        Response::error('Bâtiment introuvable.', 404);
    }

    AuthorizationMiddleware::requireHotelAccess($user, (int) $hotelId);

    (new FloorController())->listByBuilding($buildingId);
} catch (Throwable $exception) {
    Response::error('Une erreur est survenue.', 500);
}
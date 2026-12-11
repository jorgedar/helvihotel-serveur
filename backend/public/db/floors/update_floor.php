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
    if (Request::getMethod() !== 'POST') {
        Response::error('Méthode non autorisée.', 405);
    }

    $user = AuthMiddleware::requireAuthenticated();

    AuthorizationMiddleware::requireRole(Authorization::ROLE_ADMIN);

    $data = Request::getJsonBody();

    if (
        !isset($data['id'], $data['floor'])
        || !is_numeric($data['id'])
        || !is_string($data['floor'])
    ) {
        Response::error('Données manquantes ou invalides.', 400);
    }

    $floorId = (int) $data['id'];

    if ($floorId <= 0) {
        Response::error('Identifiant étage invalide.', 400);
    }

    $stmt = Database::getConnection()->prepare("
        SELECT hotel_id
        FROM floors
        WHERE id = :id
        LIMIT 1
    ");
    $stmt->execute(['id' => $floorId]);

    $hotelId = $stmt->fetchColumn();

    if ($hotelId === false) {
        Response::error('Étage introuvable.', 404);
    }

    AuthorizationMiddleware::requireHotelAccess($user, (int) $hotelId);

    (new FloorController())->update($floorId, $data['floor']);
} catch (Throwable $exception) {
    Response::error('Une erreur est survenue.', 500);
}
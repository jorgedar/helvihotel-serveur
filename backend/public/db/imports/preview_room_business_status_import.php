<?php

/**
 * Prévisualise un import des états métier des chambres sans modifier les données.
 */

require_once dirname(__DIR__, 3) . '/init.php';

use App\Controllers\ImportController;
use App\Core\Authorization;
use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthorizationMiddleware;

if (Request::getMethod() !== 'POST') {
    Response::error('Méthode HTTP non autorisée.', 405);
}

$user = AuthorizationMiddleware::requireAnyRole([
    Authorization::ROLE_ADMIN,
    Authorization::ROLE_GOUVERNANTE,
]);

$input = Request::getJsonBody();

if (!is_array($input)) {
    Response::error('Corps JSON invalide.', 400);
}

$hotelId = filter_var(
    $input['hotel_id'] ?? null,
    FILTER_VALIDATE_INT
);

if ($hotelId === false || $hotelId <= 0) {
    Response::error('Identifiant hôtel invalide.', 400);
}

AuthorizationMiddleware::requireHotelAccess($user, $hotelId);

try {
    $controller = new ImportController();

    $preview = $controller->previewRoomBusinessStatusImport(
        $hotelId,
        $input
    );

    Response::success('Prévisualisation des états métier effectuée.', $preview);
} catch (RuntimeException $exception) {
    Response::error($exception->getMessage(), 400);
} catch (Throwable $exception) {
    Response::error('Erreur lors de la prévisualisation des états métier.', 500);
}
<?php
declare(strict_types=1);

use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;

require_once __DIR__ . '/_notification_controller.php';

if (Request::getMethod() !== 'GET') {
    Response::error('Méthode non autorisée.', 405);
}

$user = AuthMiddleware::requireAuthenticated();

$hotelId = (int) (Request::getQueryParam('hotel_id') ?? 0);
$limit = (int) (Request::getQueryParam('limit') ?? 20);
$cursor = Request::getQueryParam('cursor');

$notificationController->list(
    $user,
    $hotelId,
    $limit,
    $cursor
);
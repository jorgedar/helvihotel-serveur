<?php
declare(strict_types=1);

use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;

require_once __DIR__ . '/_notification_controller.php';

if (Request::getMethod() !== 'POST') {
    Response::error('Méthode non autorisée.', 405);
}

$user = AuthMiddleware::requireAuthenticated();

$data = Request::getJsonBody();

$hotelId = isset($data['hotel_id']) && is_numeric($data['hotel_id'])
    ? (int) $data['hotel_id']
    : 0;

$notificationController->markAllAsRead(
    $user,
    $hotelId
);
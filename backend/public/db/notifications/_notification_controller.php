<?php
declare(strict_types=1);

use App\Core\Database;
use App\Controllers\NotificationController;
use App\Repositories\NotificationRepository;
use App\Services\NotificationService;

require_once dirname(__DIR__, 3) . '/init.php';

$pdo = Database::getConnection();

$notificationRepository = new NotificationRepository($pdo);
$notificationService = new NotificationService($notificationRepository);

$notificationController = new NotificationController(
    $notificationService
);
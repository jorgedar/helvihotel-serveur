<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Middleware\AuthorizationMiddleware;
use App\Services\NotificationService;
use App\Core\Response;

final class NotificationController
{
    public function __construct(
        private NotificationService $service
    ) {
    }

    public function list(
        array $user,
        int $hotelId,
        int $limit = 20,
        ?string $cursor = null
    ): never {
        $this->authorizeHotel($user, $hotelId);

        $result = $this->service->listForUser(
            (int) $user['user_id'],
            $hotelId,
            $limit,
            $cursor
        );

        Response::success(
            'Notifications récupérées.',
            $result
        );
    }

    public function countUnread(
        array $user,
        int $hotelId
    ): never {
        $this->authorizeHotel($user, $hotelId);

        $count = $this->service->countUnread(
            (int) $user['user_id'],
            $hotelId
        );

        Response::success(
            'Nombre de notifications non lues récupéré.',
            [
                'count' => $count,
            ]
        );
    }

    public function markAllAsRead(
        array $user,
        int $hotelId
    ): never {
        $this->authorizeHotel($user, $hotelId);

        $this->service->markAllAsRead(
            (int) $user['user_id'],
            $hotelId
        );

        Response::success(
            'Toutes les notifications ont été marquées comme lues.'
        );
    }

    private function authorizeHotel(
        array $user,
        int $hotelId
    ): void {
        if ($hotelId <= 0) {
            Response::error('Identifiant hôtel invalide.', 422);
        }

        AuthorizationMiddleware::requireHotelAccess(
            $user,
            $hotelId
        );
    }
}
<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Response;
use App\Services\LogStateRoomService;
use InvalidArgumentException;
use PDOException;
use RuntimeException;

final class LogStateRoomController
{
    private LogStateRoomService $service;

    public function __construct()
    {
        $this->service = new LogStateRoomService();
    }

    public function getHotelIdByRoom(int $roomId): int
    {
        return $this->service->getHotelIdByRoom($roomId);
    }

    public function roomHistory(int $roomId, string $date): never
    {
        try {
            $data = $this->service->getRoomHistory($roomId, $date);

            Response::success(
                'Historique de la chambre récupéré avec succès.',
                $data
            );
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 400);
        } catch (RuntimeException $e) {
            Response::error($e->getMessage(), 404);
        } catch (PDOException $e) {
            Response::error('Erreur lors de la récupération de l’historique.', 500);
        }
    }

    public function hotelHistory(int $hotelId, string $date): never
    {
        try {
            $data = $this->service->getHotelHistory($hotelId, $date);

            Response::success(
                'Historique des chambres récupéré avec succès.',
                $data
            );
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 400);
        } catch (PDOException $e) {
            Response::error('Erreur lors de la récupération des historiques.', 500);
        }
    }
}
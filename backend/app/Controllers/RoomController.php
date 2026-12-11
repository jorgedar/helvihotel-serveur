<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Services\RoomService;
use App\Core\Response;
use InvalidArgumentException;
use OutOfBoundsException;
use PDOException;
use RuntimeException;
use Throwable;

final class RoomController
{
    private RoomService $roomService;

    public function __construct(?RoomService $roomService = null)
    {
        $this->roomService = $roomService ?? new RoomService();
    }

    public function listByHotel(int $hotelId): never
    {
        try {
            $rooms = $this->roomService->getByHotel($hotelId);

            Response::success(
                'Chambres de l’hôtel récupérées avec succès.',
                ['rooms' => $rooms]
            );
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 400);
        } catch (PDOException $e) {
            Response::error('Erreur lors de la récupération des chambres.', 500);
        } catch (Throwable $e) {
            Response::error('Une erreur inattendue est survenue.', 500);
        }
    }

    public function listByHotelGroupedByBuilding(int $hotelId): never
    {
        try {
            $rooms = $this->roomService->getByHotelGroupedByBuilding($hotelId);

            Response::success(
                'Chambres regroupées par bâtiment récupérées avec succès.',
                ['buildings' => $rooms]
            );
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 400);
        } catch (PDOException $e) {
            Response::error(
                'Erreur lors de la récupération des chambres par bâtiment.',
                500
            );
        } catch (Throwable $e) {
            Response::error('Une erreur inattendue est survenue.', 500);
        }
    }

    public function listByBuilding(int $buildingId): never
    {
        try {
            $rooms = $this->roomService->getByBuilding($buildingId);

            Response::success(
                'Chambres du bâtiment récupérées avec succès.',
                ['rooms' => $rooms]
            );
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 400);
        } catch (PDOException $e) {
            Response::error(
                'Erreur lors de la récupération des chambres du bâtiment.',
                500
            );
        } catch (Throwable $e) {
            Response::error('Une erreur inattendue est survenue.', 500);
        }
    }

    public function listByFloor(int $floorId): never
    {
        try {
            $rooms = $this->roomService->getByFloor($floorId);

            Response::success(
                'Chambres de l’étage récupérées avec succès.',
                ['rooms' => $rooms]
            );
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 400);
        } catch (PDOException $e) {
            Response::error(
                'Erreur lors de la récupération des chambres de l’étage.',
                500
            );
        } catch (Throwable $e) {
            Response::error('Une erreur inattendue est survenue.', 500);
        }
    }

    public function details(int $roomId): never
    {
        try {
            $room = $this->roomService->getDetails($roomId);

            Response::success(
                'Détails de la chambre récupérés avec succès.',
                ['room' => $room]
            );
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 400);
        } catch (OutOfBoundsException $e) {
            Response::error($e->getMessage(), 404);
        } catch (PDOException $e) {
            Response::error(
                'Erreur lors de la récupération des détails de la chambre.',
                500
            );
        } catch (Throwable $e) {
            Response::error('Une erreur inattendue est survenue.', 500);
        }
    }

    public function create(array $data): never
    {
        try {
            $roomId = $this->roomService->create($data);

            Response::success(
                'Chambre créée avec succès.',
                ['room_id' => $roomId],
                201
            );
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 400);
        } catch (PDOException $e) {
            Response::error(
                'Erreur lors de la création de la chambre.',
                500
            );
        } catch (Throwable $e) {
            Response::error('Une erreur inattendue est survenue.', 500);
        }
    }

    public function update(int $roomId, array $data): never
    {
        try {
            $this->roomService->update($roomId, $data);

            Response::success(
                'Chambre modifiée avec succès.',
                ['room_id' => $roomId]
            );
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 400);
        } catch (OutOfBoundsException $e) {
            Response::error($e->getMessage(), 404);
        } catch (PDOException $e) {
            Response::error(
                'Erreur lors de la modification de la chambre.',
                500
            );
        } catch (RuntimeException $e) {
            Response::error($e->getMessage(), 500);
        } catch (Throwable $e) {
            Response::error('Une erreur inattendue est survenue.', 500);
        }
    }

    public function delete(int $roomId): never
    {
        try {
            $this->roomService->delete($roomId);

            Response::success(
                'Chambre supprimée avec succès.',
                ['room_id' => $roomId]
            );
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 400);
        } catch (OutOfBoundsException $e) {
            Response::error($e->getMessage(), 404);
        } catch (PDOException $e) {
            Response::error(
                'Erreur lors de la suppression de la chambre.',
                500
            );
        } catch (Throwable $e) {
            Response::error('Une erreur inattendue est survenue.', 500);
        }
    }

    public function updateStateRoom(array $data): never
    {
        try {
            $this->roomService->updateStateRoom($data);

            Response::success(
                'État de la chambre mis à jour et journalisé avec succès.',
                [
                    'room_id' => (int) $data['room_id'],
                    'new_state_id' => (int) $data['new_state_id'],
                ]
            );
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 400);
        } catch (OutOfBoundsException $e) {
            Response::error($e->getMessage(), 404);
        } catch (PDOException $e) {
            Response::error(
                'Erreur lors de la mise à jour de l’état de la chambre.',
                500
            );
        } catch (Throwable $e) {
            Response::error('Une erreur inattendue est survenue.', 500);
        } 
    }
}
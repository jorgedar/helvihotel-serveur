<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Response;
use App\Repositories\FloorRepository;
use App\Services\FloorService;
use InvalidArgumentException;
use PDOException;
use RuntimeException;
use Throwable;

class FloorController
{
    private FloorService $service;

    public function __construct()
    {
        $db = \App\Core\Database::getConnection();

        $this->service = new FloorService(
            new FloorRepository($db)
        );
    }

    public function listByHotel(int $hotelId): never
    {
        try {
            $floors = $this->service->listByHotel($hotelId);

            Response::success(
                'Liste des étages récupérée.',
                ['floors' => $floors]
            );
        } catch (InvalidArgumentException $exception) {
            Response::error($exception->getMessage(), 400);
        } catch (Throwable $exception) {
            Response::error('Impossible de récupérer les étages.', 500);
        }
    }

    public function listByBuilding(int $buildingId): never
    {
        try {
            $floors = $this->service->listByBuilding($buildingId);

            Response::success(
                'Liste des étages récupérée.',
                ['floors' => $floors]
            );
        } catch (InvalidArgumentException $exception) {
            Response::error($exception->getMessage(), 400);
        } catch (Throwable $exception) {
            Response::error('Impossible de récupérer les étages.', 500);
        }
    }

    public function details(int $floorId): never
    {
        try {
            $floor = $this->service->getDetails($floorId);

            Response::success(
                'Détail de l’étage récupéré.',
                ['floor' => $floor]
            );
        } catch (InvalidArgumentException $exception) {
            Response::error($exception->getMessage(), 400);
        } catch (RuntimeException $exception) {
            Response::error($exception->getMessage(), 404);
        } catch (Throwable $exception) {
            Response::error('Impossible de récupérer cet étage.', 500);
        }
    }

    public function create(
        string $floor,
        int $hotelId,
        int $buildingId
    ): never {
        try {
            $createdFloor = $this->service->create(
                $floor,
                $hotelId,
                $buildingId
            );

            Response::success(
                'Étage créé avec succès.',
                ['floor' => $createdFloor],
                201
            );
        } catch (InvalidArgumentException $exception) {
            Response::error($exception->getMessage(), 400);
        } catch (RuntimeException $exception) {
            Response::error($exception->getMessage(), 409);
        } catch (Throwable $exception) {
            Response::error('Impossible de créer cet étage.', 500);
        }
    }

    public function update(int $floorId, string $floor): never
    {
        try {
            $this->service->update($floorId, $floor);

            Response::success('Étage modifié avec succès.');
        } catch (InvalidArgumentException $exception) {
            Response::error($exception->getMessage(), 400);
        } catch (RuntimeException $exception) {
            $statusCode = str_contains(
                $exception->getMessage(),
                'existe déjà'
            ) ? 409 : 404;

            Response::error($exception->getMessage(), $statusCode);
        } catch (Throwable $exception) {
            Response::error('Impossible de modifier cet étage.', 500);
        }
    }

    public function delete(int $floorId): never
    {
        try {
            $this->service->delete($floorId);

            Response::success('Étage supprimé avec succès.');
        } catch (InvalidArgumentException $exception) {
            Response::error($exception->getMessage(), 400);
        } catch (RuntimeException $exception) {
            $statusCode = str_contains(
                $exception->getMessage(),
                'chambres'
            ) ? 409 : 404;

            Response::error($exception->getMessage(), $statusCode);
        } catch (Throwable $exception) {
            Response::error('Impossible de supprimer cet étage.', 500);
        }
    }
}
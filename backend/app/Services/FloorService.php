<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\FloorRepository;
use InvalidArgumentException;
use PDOException;
use RuntimeException;

class FloorService
{
    private FloorRepository $repository;

    public function __construct(FloorRepository $repository)
    {
        $this->repository = $repository;
    }

    public function listByHotel(int $hotelId): array
    {
        $this->validateId($hotelId, 'hôtel');

        return $this->repository->findAllByHotel($hotelId);
    }

    public function listByBuilding(int $buildingId): array
    {
        $this->validateId($buildingId, 'bâtiment');

        return $this->repository->findAllByBuilding($buildingId);
    }

    public function getDetails(int $floorId): array
    {
        $this->validateId($floorId, 'étage');

        $floor = $this->repository->findDetails($floorId);

        if ($floor === null) {
            throw new RuntimeException('Étage introuvable.');
        }

        return $floor;
    }

    public function create(
        string $floor,
        int $hotelId,
        int $buildingId
    ): array {
        $floor = $this->validateFloorLabel($floor);
        $this->validateId($hotelId, 'hôtel');
        $this->validateId($buildingId, 'bâtiment');

        if (!$this->repository->buildingBelongsToHotel($buildingId, $hotelId)) {
            throw new InvalidArgumentException(
                'Le bâtiment sélectionné n’appartient pas à cet hôtel.'
            );
        }

        try {
            $floorId = $this->repository->create(
                $floor,
                $hotelId,
                $buildingId
            );
        } catch (PDOException $exception) {
            if ((int) ($exception->errorInfo[1] ?? 0) === 1062) {
                throw new RuntimeException(
                    'Un étage portant ce nom existe déjà dans ce bâtiment.'
                );
            }

            throw $exception;
        }

        return [
            'id' => $floorId,
            'floor' => $floor,
            'hotel_id' => $hotelId,
            'building_id' => $buildingId,
        ];
    }

    public function update(int $floorId, string $floor): void
    {
        $this->validateId($floorId, 'étage');
        $floor = $this->validateFloorLabel($floor);

        if (!$this->repository->exists($floorId)) {
            throw new RuntimeException('Étage introuvable.');
        }

        try {
            $this->repository->update($floorId, $floor);
        } catch (PDOException $exception) {
            if ((int) ($exception->errorInfo[1] ?? 0) === 1062) {
                throw new RuntimeException(
                    'Un étage portant ce nom existe déjà dans ce bâtiment.'
                );
            }

            throw $exception;
        }
    }

    public function delete(int $floorId): void
    {
        $this->validateId($floorId, 'étage');

        if (!$this->repository->exists($floorId)) {
            throw new RuntimeException('Étage introuvable.');
        }

        try {
            $deleted = $this->repository->delete($floorId);

            if (!$deleted) {
                throw new RuntimeException('Impossible de supprimer cet étage.');
            }
        } catch (PDOException $exception) {
            if ((int) ($exception->errorInfo[1] ?? 0) === 1451) {
                throw new RuntimeException(
                    'Impossible de supprimer cet étage : des chambres y sont encore rattachées.'
                );
            }

            throw $exception;
        }
    }

    private function validateFloorLabel(string $floor): string
    {
        $floor = trim($floor);

        if ($floor === '') {
            throw new InvalidArgumentException(
                'Le nom de l’étage est obligatoire.'
            );
        }

        if (mb_strlen($floor) > 10) {
            throw new InvalidArgumentException(
                'Le nom de l’étage ne peut pas dépasser 10 caractères.'
            );
        }

        return $floor;
    }

    private function validateId(int $id, string $label): void
    {
        if ($id <= 0) {
            throw new InvalidArgumentException(
                'Identifiant ' . $label . ' invalide.'
            );
        }
    }
}
<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\BuildingRepository;
use DomainException;
use InvalidArgumentException;
use PDOException;
use RuntimeException;

final class BuildingService
{
    private BuildingRepository $repository;

    public function __construct()
    {
        $this->repository = new BuildingRepository();
    }

    public function getAllByCompany(int $companyId): array
    {
        $this->validatePositiveId($companyId, 'company_id');

        return [
            'buildings' => $this->repository->findAllByCompany($companyId)
        ];
    }

    public function getAllByHotel(int $hotelId): array
    {
        $this->validatePositiveId($hotelId, 'hotel_id');

        return [
            'buildings' => $this->repository->findAllByHotel($hotelId)
        ];
    }

    public function getHotelIdByBuilding(int $buildingId): int
    {
        $this->validatePositiveId($buildingId, 'building_id');

        $hotelId = $this->repository->findHotelIdByBuilding($buildingId);

        if ($hotelId === null) {
            throw new RuntimeException('Bâtiment introuvable.');
        }

        return $hotelId;
    }

    public function getDetails(int $buildingId): array
    {
        $this->validatePositiveId($buildingId, 'building_id');

        $building = $this->repository->findDetails($buildingId);

        if ($building === null) {
            throw new RuntimeException('Bâtiment introuvable.');
        }

        return ['building' => $building];
    }

    public function create(string $name, int $hotelId): array
    {
        $name = $this->validateName($name);
        $this->validatePositiveId($hotelId, 'hotel_id');

        if ($this->repository->nameExists($hotelId, $name)) {
            throw new DomainException(
                'Un bâtiment portant ce nom existe déjà dans cet hôtel.'
            );
        }

        try {
            $newId = $this->repository->create($name, $hotelId);
        } catch (PDOException $e) {
            if ($this->isDuplicateKey($e)) {
                throw new DomainException(
                    'Un bâtiment portant ce nom existe déjà dans cet hôtel.'
                );
            }

            throw $e;
        }

        return [
            'building' => [
                'id' => $newId,
                'name' => $name,
                'hotel_id' => $hotelId
            ]
        ];
    }

    public function update(int $buildingId, string $name): array
    {
        $this->validatePositiveId($buildingId, 'id');
        $name = $this->validateName($name);

        $hotelId = $this->repository->findHotelIdByBuilding($buildingId);

        if ($hotelId === null) {
            throw new RuntimeException('Bâtiment introuvable.');
        }

        if ($this->repository->nameExists($hotelId, $name, $buildingId)) {
            throw new DomainException(
                'Un bâtiment portant ce nom existe déjà dans cet hôtel.'
            );
        }

        try {
            $this->repository->update($buildingId, $name);
        } catch (PDOException $e) {
            if ($this->isDuplicateKey($e)) {
                throw new DomainException(
                    'Un bâtiment portant ce nom existe déjà dans cet hôtel.'
                );
            }

            throw $e;
        }

        return [
            'building' => [
                'id' => $buildingId,
                'name' => $name,
                'hotel_id' => $hotelId
            ]
        ];
    }

    public function delete(int $buildingId): void
    {
        $this->validatePositiveId($buildingId, 'id');

        try {
            $deleted = $this->repository->delete($buildingId);
        } catch (PDOException $e) {
            if ($this->isForeignKeyConstraintViolation($e)) {
                throw new DomainException(
                    'Impossible de supprimer ce bâtiment : il contient encore des étages.'
                );
            }

            throw $e;
        }

        if (!$deleted) {
            throw new RuntimeException('Bâtiment introuvable.');
        }
    }

    private function validateName(string $name): string
    {
        $name = trim($name);

        if ($name === '') {
            throw new InvalidArgumentException(
                'Le nom du bâtiment est obligatoire.'
            );
        }

        if (mb_strlen($name) > 100) {
            throw new InvalidArgumentException(
                'Le nom du bâtiment ne peut pas dépasser 100 caractères.'
            );
        }

        return $name;
    }

    private function validatePositiveId(int $id, string $field): void
    {
        if ($id <= 0) {
            throw new InvalidArgumentException(
                "Le champ {$field} doit être un identifiant valide."
            );
        }
    }

    private function isDuplicateKey(PDOException $e): bool
    {
        return (int) ($e->errorInfo[1] ?? 0) === 1062;
    }

    private function isForeignKeyConstraintViolation(PDOException $e): bool
    {
        return (int) ($e->errorInfo[1] ?? 0) === 1451;
    }
}
<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Response;
use App\Services\BuildingService;
use DomainException;
use InvalidArgumentException;
use PDOException;
use RuntimeException;

final class BuildingController
{
    private BuildingService $service;

    public function __construct()
    {
        $this->service = new BuildingService();
    }

    public function getAllByCompany(int $companyId): never
    {
        try {
            Response::success(
                'Bâtiments récupérés avec succès.',
                $this->service->getAllByCompany($companyId)
            );
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 400);
        } catch (PDOException $e) {
            Response::error('Erreur lors de la récupération des bâtiments.', 500);
        }
    }

    public function getAllByHotel(int $hotelId): never
    {
        try {
            Response::success(
                'Bâtiments récupérés avec succès.',
                $this->service->getAllByHotel($hotelId)
            );
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 400);
        } catch (PDOException $e) {
            Response::error('Erreur lors de la récupération des bâtiments.', 500);
        }
    }

    public function getHotelIdByBuilding(int $buildingId): int
    {
        return $this->service->getHotelIdByBuilding($buildingId);
    }

    public function details(int $buildingId): never
    {
        try {
            Response::success(
                'Détails du bâtiment récupérés avec succès.',
                $this->service->getDetails($buildingId)
            );
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 400);
        } catch (RuntimeException $e) {
            Response::error($e->getMessage(), 404);
        } catch (PDOException $e) {
            Response::error('Erreur lors de la récupération du bâtiment.', 500);
        }
    }

    public function create(string $name, int $hotelId): never
    {
        try {
            Response::success(
                'Bâtiment créé avec succès.',
                $this->service->create($name, $hotelId),
                201
            );
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 400);
        } catch (DomainException $e) {
            Response::error($e->getMessage(), 409);
        } catch (PDOException $e) {
            Response::error('Erreur lors de la création du bâtiment.', 500);
        }
    }

    public function update(int $buildingId, string $name): never
    {
        try {
            Response::success(
                'Bâtiment modifié avec succès.',
                $this->service->update($buildingId, $name)
            );
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 400);
        } catch (RuntimeException $e) {
            Response::error($e->getMessage(), 404);
        } catch (DomainException $e) {
            Response::error($e->getMessage(), 409);
        } catch (PDOException $e) {
            Response::error('Erreur lors de la modification du bâtiment.', 500);
        }
    }

    public function delete(int $buildingId): never
    {
        try {
            $this->service->delete($buildingId);

            Response::success('Bâtiment supprimé avec succès.');
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 400);
        } catch (RuntimeException $e) {
            Response::error($e->getMessage(), 404);
        } catch (DomainException $e) {
            Response::error($e->getMessage(), 409);
        } catch (PDOException $e) {
            Response::error('Erreur lors de la suppression du bâtiment.', 500);
        }
    }
}
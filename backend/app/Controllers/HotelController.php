<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Response;
use App\Repositories\HotelRepository;
use App\Services\HotelService;
use InvalidArgumentException;
use OutOfBoundsException;
use PDOException;

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - HOTEL CONTROLLER
|--------------------------------------------------------------------------
| Traite les opérations HTTP de gestion des hôtels.
*/

final class HotelController
{
    private HotelService $hotelService;

    public function __construct(?HotelService $hotelService = null)
    {
        if ($hotelService !== null) {
            $this->hotelService = $hotelService;
            return;
        }

        $db = Database::getConnection();

        $repository = new HotelRepository($db);

        $this->hotelService = new HotelService($repository);
    }

    /**
     * Retourne les hôtels de l'entreprise de l'Admin connecté.
     */
    public function list(array $user): never
    {
        try {
            $hotels = $this->hotelService->getHotelsForCompany(
                (int) ($user['company_id'] ?? 0)
            );

            Response::success(
                'Liste des hôtels récupérée.',
                ['hotels' => $hotels]
            );
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 403);
        } catch (PDOException $e) {
            Response::error(
                'Impossible de récupérer les hôtels.',
                500
            );
        }
    }

    /**
     * Retourne les informations générales d'un hôtel.
     */
    public function infos(int $hotelId): never
    {
        try {
            $hotel = $this->hotelService->getHotel($hotelId);

            Response::success(
                'Informations de l’hôtel récupérées.',
                ['hotel' => $hotel]
            );
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 400);
        } catch (OutOfBoundsException $e) {
            Response::error($e->getMessage(), 404);
        } catch (PDOException $e) {
            Response::error(
                'Impossible de récupérer les informations de l’hôtel.',
                500
            );
        }
    }

    /**
     * Retourne un hôtel avec ses bâtiments, étages et chambres.
     */
    public function details(int $hotelId): never
    {
        try {
            $hotel = $this->hotelService->getHotelDetails($hotelId);

            Response::success(
                'Détails de l’hôtel récupérés.',
                ['hotel' => $hotel]
            );
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 400);
        } catch (OutOfBoundsException $e) {
            Response::error($e->getMessage(), 404);
        } catch (PDOException $e) {
            Response::error(
                'Impossible de récupérer les détails de l’hôtel.',
                500
            );
        }
    }

    /**
     * Crée un hôtel dans l'entreprise de l'Admin connecté.
     */
    public function create(array $user, array $data): never
    {
        try {
            $hotel = $this->hotelService->createHotel($user, $data);

            Response::success(
                'Hôtel créé avec succès.',
                ['hotel' => $hotel],
                201
            );
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 400);
        } catch (PDOException $e) {
            Response::error(
                'Impossible de créer l’hôtel.',
                500
            );
        }
    }

    /**
     * Modifie les informations d'un hôtel.
     */
    public function update(int $hotelId, array $data): never
    {
        try {
            $hotel = $this->hotelService->updateHotel($hotelId, $data);

            Response::success(
                'Hôtel modifié avec succès.',
                ['hotel' => $hotel]
            );
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 400);
        } catch (OutOfBoundsException $e) {
            Response::error($e->getMessage(), 404);
        } catch (PDOException $e) {
            Response::error(
                'Impossible de modifier l’hôtel.',
                500
            );
        }
    }

    /**
     * Supprime un hôtel après vérification de ses dépendances.
     */
    public function delete(int $hotelId): never
    {
        try {
            $this->hotelService->deleteHotel($hotelId);

            Response::success(
                'Hôtel supprimé avec succès.'
            );
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 409);
        } catch (OutOfBoundsException $e) {
            Response::error($e->getMessage(), 404);
        } catch (PDOException $e) {
            Response::error(
                'Impossible de supprimer cet hôtel : des données y sont encore associées.',
                409
            );
        }
    }
}
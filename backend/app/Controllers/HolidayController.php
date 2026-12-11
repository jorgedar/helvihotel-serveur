<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Authorization;
use App\Core\Response;
use App\Middleware\AuthorizationMiddleware;
use App\Services\HolidayService;
use DomainException;

/**
 * Gère les requêtes HTTP du domaine des absences.
 */
class HolidayController
{
    public function __construct(
        private HolidayService $service
    ) {
    }

    public function listByHotel(array $user, int $hotelId): never
    {
        $this->authorizeManager();

        AuthorizationMiddleware::requireHotelAccess($user, $hotelId);

        try {
            $data = $this->service->listByHotel($hotelId);

            Response::success('Absences récupérées.', $data);
        } catch (DomainException $e) {
            Response::error($e->getMessage(), 400);
        }
    }

    public function listByWorker(array $user, int $workerId): never
    {
        $this->authorizeManager();

        try {
            $worker = $this->service->getWorkerContext($workerId);

            AuthorizationMiddleware::requireHotelAccess(
                $user,
                (int) $worker['hotel_id']
            );

            $data = $this->service->listByWorker($workerId);

            Response::success(
                'Absences de l’employé récupérées.',
                $data
            );
        } catch (DomainException $e) {
            Response::error($e->getMessage(), 404);
        }
    }

    public function listWorkersAndHolidaysByHotel(
        array $user,
        int $hotelId
    ): never {
        $this->authorizeManager();

        AuthorizationMiddleware::requireHotelAccess($user, $hotelId);

        try {
            $data = $this->service->listWorkersAndHolidaysByHotel($hotelId);

            Response::success(
                'Employés et absences récupérés.',
                $data
            );
        } catch (DomainException $e) {
            Response::error($e->getMessage(), 400);
        }
    }

    public function create(array $user, array $data): never
    {
        $this->authorizeManager();

        try {
            if (empty($data['hotel_id'])) {
                throw new DomainException('Hôtel obligatoire.');
            }

            AuthorizationMiddleware::requireHotelAccess(
                $user,
                (int) $data['hotel_id']
            );

            if (empty($user['worker_id'])) {
                throw new DomainException(
                    'Impossible d’identifier le créateur de l’absence.'
                );
            }

            $holiday = $this->service->create(
                $data,
                (int) $user['worker_id']
            );

            Response::success('Absence créée.', $holiday, 201);
        } catch (DomainException $e) {
            Response::error($e->getMessage(), 400);
        }
    }

    public function update(array $user, array $data): never
    {
        $this->authorizeManager();

        try {
            if (empty($data['id'])) {
                throw new DomainException(
                    'Identifiant de l’absence obligatoire.'
                );
            }

            $current = $this->service->getHolidayContext(
                (int) $data['id']
            );

            // Vérifier l'accès à l'hôtel actuel de l'absence.
            AuthorizationMiddleware::requireHotelAccess(
                $user,
                (int) $current['hotel_id']
            );

            if (empty($data['hotel_id'])) {
                throw new DomainException('Hôtel obligatoire.');
            }

            // Vérifier également l'accès à l'hôtel de destination.
            AuthorizationMiddleware::requireHotelAccess(
                $user,
                (int) $data['hotel_id']
            );

            $holiday = $this->service->update($data);

            Response::success('Absence modifiée.', $holiday);
        } catch (DomainException $e) {
            Response::error($e->getMessage(), 400);
        }
    }

    public function delete(array $user, int $holidayId): never
    {
        $this->authorizeManager();

        try {
            $holiday = $this->service->getHolidayContext($holidayId);

            AuthorizationMiddleware::requireHotelAccess(
                $user,
                (int) $holiday['hotel_id']
            );

            $this->service->delete($holidayId);

            Response::success('Absence supprimée.');
        } catch (DomainException $e) {
            Response::error($e->getMessage(), 404);
        }
    }

    private function authorizeManager(): void
    {
        AuthorizationMiddleware::requireAnyRole([
            Authorization::ROLE_ADMIN,
            Authorization::ROLE_GOUVERNANTE,
        ]);
    }
}
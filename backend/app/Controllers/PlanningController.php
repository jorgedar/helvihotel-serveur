<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Middleware\AuthorizationMiddleware;
use App\Repositories\PlanningRepository;
use App\Services\PlanningService;
use RuntimeException;

/**
 * Contrôle les accès et orchestre les opérations du planning.
 */
final class PlanningController
{
    private PlanningService $service;
    private PlanningRepository $repository;
    private AuthorizationMiddleware $authorization;

    public function __construct(
        ?PlanningService $service = null,
        ?PlanningRepository $repository = null
    ) {
        $this->repository = $repository ?? new PlanningRepository();
        $this->service = $service ?? new PlanningService($this->repository);
        $this->authorization = new AuthorizationMiddleware();
    }

    public function getPlanningDayHotel(
        array $user,
        int $hotelId,
        string $date
    ): array {
        $this->authorizeHotel($user, $hotelId);

        return $this->service->getPlanningDayHotel($hotelId, $date);
    }

    public function getPlanningDayHotelGroupedByBuilding(
        array $user,
        int $hotelId,
        string $date
    ): array {
        $this->authorizeHotel($user, $hotelId);

        return $this->service->getPlanningDayHotelGroupedByBuilding(
            $hotelId,
            $date
        );
    }

    public function getPlanningDayWorker(
        array $user,
        int $workerId,
        string $date
    ): array {
        $worker = $this->requireWorker($workerId);

        $this->authorizeHotel($user, (int) $worker['hotel_id']);

        return $this->service->getPlanningDayWorker($workerId, $date);
    }

    public function listRoomsWorkerPlanning(
        array $user,
        int $workerId,
        string $date
    ): array {
        $worker = $this->requireWorker($workerId);

        $this->authorizeHotel($user, (int) $worker['hotel_id']);

        return $this->service->listRoomsWorkerPlanning($workerId, $date);
    }

    public function listWorkersDayPlanningHotel(
        array $user,
        int $hotelId
    ): array {
        $this->authorizeHotel($user, $hotelId);

        return $this->service->listWorkersDayPlanningHotel($hotelId);
    }

    public function checkIfRoomOnPlanning(
        array $user,
        int $roomId,
        string $date
    ): array {
        if ($roomId <= 0) {
            throw new RuntimeException('Chambre invalide.');
        }

        $hotelId = $this->repository->findRoomHotelId($roomId);

        if ($hotelId === null) {
            throw new RuntimeException('Chambre introuvable.');
        }

        $this->authorizeHotel($user, $hotelId);

        return $this->service->checkIfRoomOnPlanning($roomId, $date);
    }

    public function getRoomsInOutPlanningDayByStatus(
        array $user,
        int $hotelId,
        string $date
    ): array {
        $this->authorizeHotel($user, $hotelId);

        return $this->service->getRoomsInOutPlanningDayByStatus(
            $hotelId,
            $date
        );
    }

    public function getRoomsOutsidePlanning(
        array $user,
        int $hotelId,
        string $date
    ): array {
        $this->authorizeHotel($user, $hotelId);

        return $this->service->getRoomsOutsidePlanning($hotelId, $date);
    }

    public function assignWorkerToRoomPlanning(
        array $user,
        array $data
    ): array {
        $hotelId = $this->requiredBodyId($data, 'hotel_id');

        $this->authorizeHotel($user, $hotelId);

        return $this->service->assignWorkerToRoomPlanning($data, $user);
    }

    public function changeWorkerOfRoomPlanning(
        array $user,
        array $data
    ): array {
        $planningId = $this->requiredBodyId($data, 'planning_id');

        $planning = $this->repository->findPlanningById($planningId);

        if (!$planning) {
            throw new RuntimeException('Affectation introuvable.');
        }

        $this->authorizeHotel($user, (int) $planning['hotel_id']);

        return $this->service->changeWorkerOfRoomPlanning($data, $user);
    }

    public function createOrRefreshPlanningHotel(
        array $user,
        array $data
    ): array {
        $hotelId = $this->requiredBodyId($data, 'hotel_id');
        $date = $this->requiredBodyString($data, 'date');

        $this->authorizeHotel($user, $hotelId);

        $createdBy = (int) ($user['worker_id'] ?? 0);

        if ($createdBy <= 0) {
            throw new RuntimeException(
                'Impossible d’identifier l’employé connecté.'
            );
        }

        return $this->service->createOrRefreshPlanningHotel(
            $hotelId,
            $date,
            $createdBy
        );
    }

    public function refreshPlanningHotel(
        array $user,
        array $data
    ): array {
        $hotelId = $this->requiredBodyId($data, 'hotel_id');
        $date = $this->requiredBodyString($data, 'date');

        $this->authorizeHotel($user, $hotelId);

        $createdBy = (int) ($user['worker_id'] ?? 0);

        if ($createdBy <= 0) {
            throw new RuntimeException(
                'Impossible d’identifier l’employé connecté.'
            );
        }

        return $this->service->refreshPlanningHotel(
            $hotelId,
            $date,
            $createdBy
        );
    }

    private function authorizeHotel(array $user, int $hotelId): void
    {
        if ($hotelId <= 0) {
            throw new RuntimeException('Hôtel invalide.');
        }

        $this->authorization->requireHotelAccess($user, $hotelId);
    }

    private function requireWorker(int $workerId): array
    {
        if ($workerId <= 0) {
            throw new RuntimeException('Employé invalide.');
        }

        $worker = $this->repository->findWorker($workerId);

        if (!$worker || empty($worker['hotel_id'])) {
            throw new RuntimeException(
                'Employé introuvable ou sans hôtel affecté.'
            );
        }

        return $worker;
    }

    private function requiredBodyId(array $data, string $key): int
    {
        if (!isset($data[$key]) || !is_numeric($data[$key])) {
            throw new RuntimeException(
                'Le champ ' . $key . ' est obligatoire.'
            );
        }

        $value = (int) $data[$key];

        if ($value <= 0) {
            throw new RuntimeException(
                'Le champ ' . $key . ' est invalide.'
            );
        }

        return $value;
    }

    private function requiredBodyString(array $data, string $key): string
    {
        if (!isset($data[$key]) || !is_string($data[$key])) {
            throw new RuntimeException(
                'Le champ ' . $key . ' est obligatoire.'
            );
        }

        $value = trim($data[$key]);

        if ($value === '') {
            throw new RuntimeException(
                'Le champ ' . $key . ' est obligatoire.'
            );
        }

        return $value;
    }
}
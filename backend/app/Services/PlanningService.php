<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\PlanningRepository;
use DateTime;
use RuntimeException;
use Throwable;

/**
 * Applique les règles métier du planning quotidien des chambres.
 */
final class PlanningService
{
    private PlanningRepository $repository;
    private NotificationService $notificationService;

    public function __construct(
        ?PlanningRepository $repository = null,
        ?NotificationService $notificationService = null
    ) {
        $this->repository = $repository ?? new PlanningRepository();
        $this->notificationService = $notificationService
            ?? new NotificationService();
    }

    public function getPlanningDayHotel(int $hotelId, string $date): array
    {
        $this->validateHotelDate($hotelId, $date);

        return $this->repository->findPlanningDayHotel($hotelId, $date);
    }

    public function getPlanningDayWorker(int $workerId, string $date): array
    {
        $this->validateId($workerId, 'Employé');
        $this->validateDate($date);

        return $this->repository->findPlanningDayWorker($workerId, $date);
    }

    public function getPlanningDayHotelGroupedByBuilding(
        int $hotelId,
        string $date
    ): array {
        $this->validateHotelDate($hotelId, $date);

        return $this->repository
            ->findPlanningDayHotelGroupedByBuilding($hotelId, $date);
    }

    public function getRoomsInOutPlanningDayByStatus(
        int $hotelId,
        string $date
    ): array {
        $this->validateHotelDate($hotelId, $date);

        return $this->repository
            ->findRoomsInOutPlanningDayByStatus($hotelId, $date);
    }

    public function getRoomsOutsidePlanning(
        int $hotelId,
        string $date
    ): array {
        $this->validateHotelDate($hotelId, $date);

        return $this->repository->findRoomsOutsidePlanning($hotelId, $date);
    }

    public function listWorkersDayPlanningHotel(int $hotelId): array
    {
        $this->validateId($hotelId, 'Hôtel');

        if (!$this->repository->hotelExists($hotelId)) {
            throw new RuntimeException('Hôtel introuvable.');
        }

        return $this->repository->findWorkersDayPlanningHotel(
            $hotelId,
            date('Y-m-d')
        );
    }

    public function listRoomsWorkerPlanning(
        int $workerId,
        string $date
    ): array {
        $this->validateId($workerId, 'Employé');
        $this->validateDate($date);

        return $this->repository->findRoomsByWorkerPlanning(
            $workerId,
            $date
        );
    }

    public function checkIfRoomOnPlanning(
        int $roomId,
        string $date
    ): array {
        $this->validateId($roomId, 'Chambre');
        $this->validateDate($date);

        $planning = $this->repository->findPlanningByRoomAndDate(
            $roomId,
            $date
        );

        return [
            'exists' => $planning !== null,
            'planning' => $planning,
        ];
    }

    /**
     * Affectation manuelle d'une chambre à une femme de chambre.
     */
    public function assignWorkerToRoomPlanning(
        array $data,
        array $user
    ): array {
        $hotelId = $this->requiredInt($data, 'hotel_id');
        $roomId = $this->requiredInt($data, 'room_id');
        $workerId = $this->requiredInt($data, 'worker_id');
        $date = $this->requiredString($data, 'date');
        $createdBy = $this->actorWorkerId($user);

        $this->validateHotelDate($hotelId, $date);

        $roomHotelId = $this->repository->findRoomHotelId($roomId);

        if ($roomHotelId === null || $roomHotelId !== $hotelId) {
            throw new RuntimeException(
                'La chambre sélectionnée ne correspond pas à cet hôtel.'
            );
        }

        $worker = $this->repository->findWorker($workerId);
        $this->assertAvailableWorker($worker, $hotelId);

        if ($this->repository->workerHasHoliday(
            $workerId,
            $hotelId,
            $date
        )) {
            throw new RuntimeException(
                'Cet employé est absent à cette date.'
            );
        }

        $pdo = $this->repository->getPdo();

        try {
            $pdo->beginTransaction();

            // La recherche utilise la clé hôtel/chambre/date du planning.
            if ($this->repository->findPlanningByRoomAndDateForUpdate(
                $hotelId,
                $roomId,
                $date
            ) !== null) {
                throw new RuntimeException(
                    'Cette chambre figure déjà dans le planning de cette date.'
                );
            }

            $room = $this->repository->findRoomState($roomId);

            if (
                !$room
                || (int) $room['hotel_id'] !== $hotelId
                || (int) $room['state_room_id'] <= 0
            ) {
                throw new RuntimeException(
                    'Impossible de déterminer l’état actuel de la chambre.'
                );
            }

            $planningId = $this->repository->insertAssignment([
                'hotel_id' => $hotelId,
                'date' => $date,
                'created_by' => $createdBy,
                'room_id' => $roomId,
                'worker_id' => $workerId,
                'state_room_id' => (int) $room['state_room_id'],
            ]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $e;
        }

        // La notification est envoyée uniquement après le commit.
        $this->notificationService->createRoomAssignmentNotification([
            'worker_id' => $workerId,
            'room_id' => $roomId,
            'hotel_id' => $hotelId,
            'planning_id' => $planningId,
        ]);

        return [
            'planning_id' => $planningId,
            'hotel_id' => $hotelId,
            'room_id' => $roomId,
            'worker_id' => $workerId,
            'date' => $date,
        ];
    }

    /**
     * Réaffectation manuelle d'une chambre.
     */
    public function changeWorkerOfRoomPlanning(
        array $data,
        array $user
    ): array {
        $planningId = $this->requiredInt($data, 'planning_id');
        $roomId = $this->requiredInt($data, 'room_id');
        $workerId = $this->requiredInt($data, 'worker_id');

        $this->actorWorkerId($user);

        $pdo = $this->repository->getPdo();

        try {
            $pdo->beginTransaction();

            $planning = $this->repository->findPlanningByIdForUpdate(
                $planningId
            );

            if (
                !$planning
                || (int) $planning['room_id'] !== $roomId
            ) {
                throw new RuntimeException(
                    'Aucune affectation correspondante n’a été trouvée.'
                );
            }

            $hotelId = (int) $planning['hotel_id'];
            $date = (string) $planning['date'];
            $previousWorkerId = (int) $planning['worker_id'];

            if ($previousWorkerId === $workerId) {
                $pdo->commit();

                return [
                    'planning_id' => $planningId,
                    'room_id' => $roomId,
                    'worker_id' => $workerId,
                    'changed' => false,
                ];
            }

            $worker = $this->repository->findWorker($workerId);
            $this->assertAvailableWorker($worker, $hotelId);

            if ($this->repository->workerHasHoliday(
                $workerId,
                $hotelId,
                $date
            )) {
                throw new RuntimeException(
                    'Cet employé est absent à cette date.'
                );
            }

            $this->repository->updateWorker($planningId, $workerId);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $e;
        }

        // Pas de notification si l'affectation n'a pas changé.
        $this->notificationService->createRoomAssignmentNotification([
            'worker_id' => $workerId,
            'room_id' => $roomId,
            'hotel_id' => $hotelId,
            'planning_id' => $planningId,
        ]);

        return [
            'planning_id' => $planningId,
            'room_id' => $roomId,
            'previous_worker_id' => $previousWorkerId,
            'worker_id' => $workerId,
            'changed' => true,
        ];
    }

    public function createOrRefreshPlanningHotel(
        int $hotelId,
        string $date,
        int $createdBy
    ): array {
        $this->validateHotelDate($hotelId, $date);
        $this->validateId($createdBy, 'Créateur');

        if ($this->repository->planningExists($hotelId, $date)) {
            return $this->refreshPlanningHotel(
                $hotelId,
                $date,
                $createdBy
            );
        }

        return $this->createPlanningHotel($hotelId, $date, $createdBy);
    }

    /**
     * Création automatique du planning quotidien.
     */
    public function createPlanningHotel(
        int $hotelId,
        string $date,
        int $createdBy
    ): array {
        $this->validateHotelDate($hotelId, $date);
        $this->validateId($createdBy, 'Créateur');

        $rooms = $this->repository->findBusinessRoomsForPlanning(
            $hotelId,
            $date
        );

        if ($rooms === []) {
            return [
                'created' => 0,
                'hotel_id' => $hotelId,
                'date' => $date,
                'message' => 'Aucune chambre ne nécessite de nettoyage.',
            ];
        }

        $workers = $this->repository->findAvailableWorkersForPlanning(
            $hotelId,
            $date
        );

        if ($workers === []) {
            throw new RuntimeException(
                'Aucune femme de chambre disponible pour créer le planning.'
            );
        }

        $pdo = $this->repository->getPdo();
        $created = 0;

        try {
            $pdo->beginTransaction();

            if ($this->repository->planningExists($hotelId, $date)) {
                throw new RuntimeException(
                    'Le planning de cette date vient déjà d’être créé. Actualisez les données.'
                );
            }

            $workerCount = count($workers);

            foreach ($rooms as $index => $room) {
                $roomId = (int) $room['room_id'];
                $stateRoomId = (int) $room['state_room_id'];

                if ($roomId <= 0 || $stateRoomId <= 0) {
                    throw new RuntimeException(
                        'Une chambre ne possède pas les informations nécessaires au planning.'
                    );
                }

                $workerId = (int) $workers[$index % $workerCount]['worker_id'];

                $this->repository->insertAssignment([
                    'hotel_id' => $hotelId,
                    'date' => $date,
                    'created_by' => $createdBy,
                    'room_id' => $roomId,
                    'worker_id' => $workerId,
                    'state_room_id' => $stateRoomId,
                ]);

                $created++;
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $e;
        }

        // Aucune notification pour la création automatique.
        return [
            'created' => $created,
            'hotel_id' => $hotelId,
            'date' => $date,
        ];
    }

    /**
     * Actualise un planning existant :
     * - conserve les chambres encore nécessaires ;
     * - conserve les chambres en cours ou déjà propres ;
     * - retire les autres ;
     * - ajoute les nouvelles chambres aux employés les moins chargés.
     */
    public function refreshPlanningHotel(
        int $hotelId,
        string $date,
        int $createdBy
    ): array {
        $this->validateHotelDate($hotelId, $date);
        $this->validateId($createdBy, 'Créateur');

        $pdo = $this->repository->getPdo();

        $kept = 0;
        $removed = 0;
        $added = 0;

        try {
            $pdo->beginTransaction();

            // Relecture et verrouillage des affectations existantes.
            $existing = $this->repository->findExistingPlanning(
                $hotelId,
                $date,
                true
            );

            if ($existing === []) {
                $pdo->rollBack();

                return $this->createPlanningHotel(
                    $hotelId,
                    $date,
                    $createdBy
                );
            }

            $businessRooms = $this->repository->findBusinessRoomsForPlanning(
                $hotelId,
                $date
            );

            $businessRoomIds = [];

            foreach ($businessRooms as $room) {
                $businessRoomIds[(int) $room['room_id']] = $room;
            }

            $existingRoomIds = [];
            $removeIds = [];
            $workerLoads = [];

            foreach ($existing as $planning) {
                $planningId = (int) $planning['id'];
                $roomId = (int) $planning['room_id'];
                $workerId = (int) $planning['worker_id'];

                // Il s'agit bien de l'état actuel de rooms.
                // planning.state_room_id reste l'état historique.
                $currentStateId = (int) $planning['current_room_state_id'];

                $existingRoomIds[$roomId] = true;

                if (
                    isset($businessRoomIds[$roomId])
                    || in_array($currentStateId, [2, 3], true)
                ) {
                    $kept++;
                    $workerLoads[$workerId] =
                        ($workerLoads[$workerId] ?? 0) + 1;
                } else {
                    $removeIds[] = $planningId;
                }
            }

            $newRooms = [];

            foreach ($businessRooms as $room) {
                $roomId = (int) $room['room_id'];

                if (!isset($existingRoomIds[$roomId])) {
                    $newRooms[] = $room;
                }
            }

            $workers = [];

            if ($newRooms !== []) {
                $workers = $this->repository->findAvailableWorkersForPlanning(
                    $hotelId,
                    $date
                );

                if ($workers === []) {
                    throw new RuntimeException(
                        'Aucune femme de chambre disponible pour ajouter les nouvelles chambres au planning.'
                    );
                }

                foreach ($workers as $worker) {
                    $workerId = (int) $worker['worker_id'];
                    $workerLoads[$workerId] ??= 0;
                }
            }

            if ($removeIds !== []) {
                $removed = $this->repository->deletePlanningByIds($removeIds);
            }

            foreach ($newRooms as $room) {
                $roomId = (int) $room['room_id'];
                $stateRoomId = (int) $room['state_room_id'];

                if ($roomId <= 0 || $stateRoomId <= 0) {
                    throw new RuntimeException(
                        'Une nouvelle chambre ne possède pas les informations nécessaires au planning.'
                    );
                }

                $workerId = $this->findLeastLoadedWorker(
                    $workers,
                    $workerLoads
                );

                $this->repository->insertAssignment([
                    'hotel_id' => $hotelId,
                    'date' => $date,
                    'created_by' => $createdBy,
                    'room_id' => $roomId,
                    'worker_id' => $workerId,
                    'state_room_id' => $stateRoomId,
                ]);

                $workerLoads[$workerId]++;
                $added++;
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $e;
        }

        // Aucune notification pour les modifications automatiques.
        return [
            'kept' => $kept,
            'removed' => $removed,
            'added' => $added,
            'hotel_id' => $hotelId,
            'date' => $date,
        ];
    }

    private function findLeastLoadedWorker(
        array $workers,
        array $loads
    ): int {
        $selected = 0;
        $minimum = PHP_INT_MAX;

        foreach ($workers as $worker) {
            $workerId = (int) $worker['worker_id'];
            $load = (int) ($loads[$workerId] ?? 0);

            if ($load < $minimum) {
                $minimum = $load;
                $selected = $workerId;
            }
        }

        if ($selected <= 0) {
            throw new RuntimeException(
                'Aucun employé disponible pour cette affectation.'
            );
        }

        return $selected;
    }

    private function assertAvailableWorker(
        ?array $worker,
        int $hotelId
    ): void {
        if (
            !$worker
            || (int) ($worker['hotel_id'] ?? 0) !== $hotelId
            || (int) ($worker['type_worker_id'] ?? 0) !== 3
            || (int) ($worker['is_active'] ?? 0) !== 1
        ) {
            throw new RuntimeException(
                'Cet employé ne peut pas être affecté au planning de cet hôtel.'
            );
        }
    }

    private function actorWorkerId(array $user): int
    {
        $workerId = (int) ($user['worker_id'] ?? 0);

        if ($workerId <= 0) {
            throw new RuntimeException(
                'Impossible d’identifier l’employé connecté.'
            );
        }

        return $workerId;
    }

    private function validateHotelDate(int $hotelId, string $date): void
    {
        $this->validateId($hotelId, 'Hôtel');
        $this->validateDate($date);

        if (!$this->repository->hotelExists($hotelId)) {
            throw new RuntimeException('Hôtel introuvable.');
        }
    }

    private function validateId(int $id, string $label): void
    {
        if ($id <= 0) {
            throw new RuntimeException($label . ' invalide.');
        }
    }

    private function validateDate(string $date): void
    {
        $parsed = DateTime::createFromFormat('!Y-m-d', $date);

        if (!$parsed || $parsed->format('Y-m-d') !== $date) {
            throw new RuntimeException(
                'La date doit respecter le format YYYY-MM-DD.'
            );
        }
    }

    private function requiredInt(array $data, string $key): int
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

    private function requiredString(array $data, string $key): string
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
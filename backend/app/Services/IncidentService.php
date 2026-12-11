<?php

namespace App\Services;

use App\Repositories\IncidentRepository;
use App\Repositories\NotificationRepository;
use DateTimeImmutable;
use DomainException;
use PDO;
use Throwable;

/**
 * Applique les règles métier du domaine Incidents.
 */
class IncidentService
{
    private NotificationService $notificationService;

    public function __construct(
        private IncidentRepository $repository,
        ?NotificationService $notificationService = null
    ) {
        $this->notificationService = $notificationService
            ?? new NotificationService(
                new NotificationRepository($this->repository->getPdo())
            );
    }

    private function pdo(): PDO
    {
        return $this->repository->getPdo();
    }

    /**
     * Envoie une notification sans compromettre l'opération principale.
     *
     * Une erreur de notification ne doit jamais annuler une opération
     * métier déjà validée.
     */
    private function sendNotification(callable $callback): void
    {
        try {
            $callback();
        } catch (Throwable $e) {
            error_log(
                '[HelviHotel][Notifications][Incidents] '
                . $e->getMessage()
            );
        }
    }

    private function positiveInt(mixed $value, string $field): int
    {
        $validated = filter_var($value, FILTER_VALIDATE_INT);

        if ($validated === false || $validated <= 0) {
            throw new DomainException("Le champ {$field} est invalide.");
        }

        return (int) $validated;
    }

    private function nullablePositiveInt(mixed $value, string $field): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return $this->positiveInt($value, $field);
    }

    private function requiredText(mixed $value, string $field, int $maxLength = 255): string
    {
        if (!is_string($value)) {
            throw new DomainException("Le champ {$field} est obligatoire.");
        }

        $value = trim($value);

        if ($value === '') {
            throw new DomainException("Le champ {$field} est obligatoire.");
        }

        if (mb_strlen($value) > $maxLength) {
            throw new DomainException("Le champ {$field} est trop long.");
        }

        return $value;
    }

    private function optionalText(mixed $value, string $field, int $maxLength = 10000): ?string
    {
        if ($value === null) {
            return null;
        }

        if (!is_string($value)) {
            throw new DomainException("Le champ {$field} est invalide.");
        }

        $value = trim($value);

        if ($value === '') {
            return null;
        }

        if (mb_strlen($value) > $maxLength) {
            throw new DomainException("Le champ {$field} est trop long.");
        }

        return $value;
    }

    private function assertIncidentExists(int $incidentId): array
    {
        $incident = $this->repository->findById($incidentId);

        if ($incident === null) {
            throw new DomainException('Incident introuvable.');
        }

        return $incident;
    }

    private function assertRoomInHotel(int $roomId, int $hotelId): void
    {
        if (!$this->repository->findRoomInHotel($roomId, $hotelId)) {
            throw new DomainException('La chambre sélectionnée est invalide pour cet hôtel.');
        }
    }

    private function assertStateExists(int $stateId): void
    {
        if (!$this->repository->findStateId($stateId)) {
            throw new DomainException('État d’incident introuvable.');
        }
    }

    private function assertTypeExists(?int $typeId): void
    {
        if ($typeId !== null && !$this->repository->findTypeId($typeId)) {
            throw new DomainException('Type d’incident introuvable.');
        }
    }

    private function attachPhotos(array $incidents): array
    {
        if ($incidents === []) {
            return [];
        }

        $ids = array_map(
            static fn(array $incident): int => (int) $incident['id'],
            $incidents
        );

        $photos = $this->repository->listPhotosByIncidentIds($ids);

        foreach ($incidents as &$incident) {
            $incident['photos'] = $photos[(int) $incident['id']] ?? [];
        }
        unset($incident);

        return $incidents;
    }

    private function groupByBuilding(array $incidents): array
    {
        $buildings = [];

        foreach ($incidents as $incident) {
            $buildingId = (int) ($incident['building_id'] ?? 0);
            $floorId = (int) ($incident['floor_id'] ?? 0);
            $roomId = (int) $incident['room_id'];

            if (!isset($buildings[$buildingId])) {
                $buildings[$buildingId] = [
                    'id' => $buildingId,
                    'name' => $incident['building_name'] ?? null,
                    'floors' => [],
                ];
            }

            if (!isset($buildings[$buildingId]['floors'][$floorId])) {
                $buildings[$buildingId]['floors'][$floorId] = [
                    'id' => $floorId,
                    'floor' => $incident['floor'] ?? null,
                    'rooms' => [],
                ];
            }

            if (!isset($buildings[$buildingId]['floors'][$floorId]['rooms'][$roomId])) {
                $buildings[$buildingId]['floors'][$floorId]['rooms'][$roomId] = [
                    'id' => $roomId,
                    'room' => $incident['room'] ?? null,
                    'incidents' => [],
                ];
            }

            $buildings[$buildingId]['floors'][$floorId]['rooms'][$roomId]['incidents'][] = $incident;
        }

        foreach ($buildings as &$building) {
            $building['floors'] = array_values($building['floors']);

            foreach ($building['floors'] as &$floor) {
                $floor['rooms'] = array_values($floor['rooms']);
            }
            unset($floor);
        }
        unset($building);

        return array_values($buildings);
    }

    public function listAll(): array
    {
        return $this->attachPhotos($this->repository->listAll());
    }

    public function listByHotel(int $hotelId): array
    {
        return $this->attachPhotos($this->repository->listByHotel($hotelId));
    }

    public function listNestedByHotel(int $hotelId): array
    {
        $incidents = $this->attachPhotos(
            $this->repository->listByHotel($hotelId)
        );

        return $this->groupByBuilding($incidents);
    }

    public function listActiveByHotel(int $hotelId): array
    {
        $incidents = $this->attachPhotos(
            $this->repository->listActiveByHotel($hotelId)
        );

        return $this->groupByBuilding($incidents);
    }

    public function listByFloor(int $floorId): array
    {
        return $this->attachPhotos($this->repository->listByFloor($floorId));
    }

    public function listByRoom(int $roomId): array
    {
        return $this->attachPhotos($this->repository->listByRoom($roomId));
    }

    public function listByWorker(int $workerId): array
    {
        return $this->attachPhotos($this->repository->listByCreator($workerId));
    }

    public function details(int $incidentId): array
    {
        $incident = $this->repository->listDetailsById($incidentId);

        if ($incident === null) {
            throw new DomainException('Incident introuvable.');
        }

        $incident['photos'] = $this->repository->listPhotosByIncidentId($incidentId);

        // La V1 renvoyait une liste contenant une seule ligne.
        return [$incident];
    }

    public function listByTechnicianInProgress(int $workerId, int $hotelId): array
    {
        return $this->attachPhotos(
            $this->repository->listByTechnicianInProgress($workerId, $hotelId)
        );
    }

    public function listTechnician(int $workerId, int $hotelId): array
    {
        return [
            'disponibles' => $this->attachPhotos(
                $this->repository->listTechnicianAvailable($workerId, $hotelId)
            ),
            'pris_par_autres' => $this->attachPhotos(
                $this->repository->listTechnicianTakenByOthers($workerId, $hotelId)
            ),
            'recents' => $this->attachPhotos(
                $this->repository->listTechnicianRecentCompleted($workerId, $hotelId)
            ),
        ];
    }

    public function listGouvernante(int $hotelId): array
    {
        return $this->attachPhotos(
            $this->repository->listByGouvernante($hotelId)
        );
    }

    public function listRoomsWorkerPlanning(
        int $hotelId,
        int $workerId,
        string $date
    ): array {
        $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        if (!$parsedDate || $parsedDate->format('Y-m-d') !== $date) {
            throw new DomainException('La date du planning est invalide.');
        }

        $incidents = $this->attachPhotos(
            $this->repository->listByWorkerPlanning($hotelId, $workerId, $date)
        );

        return $this->groupByBuilding($incidents);
    }

    public function create(array $data, int $actorWorkerId): int
    {
        $title = $this->requiredText($data['title'] ?? null, 'title');
        $description = $this->optionalText($data['description'] ?? null, 'description');
        $roomId = $this->positiveInt($data['room_id'] ?? null, 'room_id');
        $stateId = $this->positiveInt($data['state_id'] ?? 1, 'state_id');
        $typeId = $this->nullablePositiveInt(
            $data['type_incident_id'] ?? null,
            'type_incident_id'
        );

        $hotelId = $this->repository->findRoomHotelId($roomId);

        if ($hotelId === null) {
            throw new DomainException('Chambre introuvable.');
        }

        $this->assertRoomInHotel($roomId, $hotelId);
        $this->assertStateExists($stateId);
        $this->assertTypeExists($typeId);

        if ($this->repository->findWorkerHotelId($actorWorkerId) !== $hotelId) {
            throw new DomainException('Le créateur ne dépend pas de cet hôtel.');
        }

        $pdo = $this->pdo();

        try {
            $pdo->beginTransaction();

            $incidentId = $this->repository->create([
                'title' => $title,
                'description' => $description,
                'room_id' => $roomId,
                'type_incident_id' => $typeId,
                'state_id' => $stateId,
                'worker_id' => $actorWorkerId,
            ]);

            $this->repository->createLog([
                'old_state_id' => null,
                'new_state_id' => $stateId,
                'action_type' => 'create',
                'comment' => null,
                'incident_id' => $incidentId,
                'worker_id' => $actorWorkerId,
            ]);

            $pdo->commit();

            // Notification des Gouvernantes si l'incident est signalé
            // par une Femme de chambre dans son état initial.
            if ($stateId === 1) {
                $this->sendNotification(function () use ($incidentId, $actorWorkerId): void {
                    $this->notificationService
                        ->createNewIncidentNotificationForManagers([
                            'incident_id' => $incidentId,
                            'creator_worker_id' => $actorWorkerId,
                            'exclude_worker_id' => $actorWorkerId,
                        ]);
                });
            }

            return $incidentId;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $e;
        }
    }

    public function updateGeneralInfo(int $incidentId, array $data): void
    {
        $this->assertIncidentExists($incidentId);

        $title = $this->requiredText($data['title'] ?? null, 'title');
        $description = $this->optionalText($data['description'] ?? null, 'description');
        $typeId = $this->nullablePositiveInt(
            $data['type_incident_id'] ?? null,
            'type_incident_id'
        );

        $this->assertTypeExists($typeId);

        $this->repository->updateGeneralInfo($incidentId, [
            'title' => $title,
            'description' => $description,
            'type_incident_id' => $typeId,
        ]);
    }

    public function updateRoomAndAssignment(int $incidentId, array $data): void
    {
        $incident = $this->assertIncidentExists($incidentId);
        $hotelId = $this->repository->findHotelId($incidentId);

        if ($hotelId === null) {
            throw new DomainException('Hôtel de l’incident introuvable.');
        }

        $roomId = $this->positiveInt($data['room_id'] ?? null, 'room_id');
        $this->assertRoomInHotel($roomId, $hotelId);

        // En V1, worker_id dans cette opération désigne l'employé affecté.
        // S'il est absent, l'affectation existante doit être conservée.
        $assignedWorkerId = array_key_exists('worker_id', $data)
            ? $this->nullablePositiveInt($data['worker_id'], 'worker_id')
            : ($incident['assigned_worker_id'] !== null
                ? (int) $incident['assigned_worker_id']
                : null);

        if (
            $assignedWorkerId !== null
            && !$this->repository->findWorkerInHotel($assignedWorkerId, $hotelId)
        ) {
            throw new DomainException('L’employé sélectionné ne dépend pas de cet hôtel.');
        }

        $this->repository->updateRoomAndAssignment(
            $incidentId,
            $roomId,
            $assignedWorkerId
        );

        // Notifier uniquement en cas de nouvelle affectation
        // ou de réaffectation effective.
        $previousWorkerId = $incident['assigned_worker_id'] !== null
            ? (int) $incident['assigned_worker_id']
            : null;

        if (
            $assignedWorkerId !== null
            && $assignedWorkerId !== $previousWorkerId
        ) {
            $this->sendNotification(function () use ($incidentId, $assignedWorkerId): void {
                $this->notificationService
                    ->createIncidentAssignmentNotification([
                        'incident_id' => $incidentId,
                        'worker_id' => $assignedWorkerId,
                    ]);
            });
        }
    }

    public function updateState(
        int $incidentId,
        array $data,
        int $actorWorkerId
    ): void {
        $newStateId = $this->positiveInt($data['state_id'] ?? null, 'state_id');
        $comment = $this->optionalText($data['comment'] ?? null, 'comment');

        $this->assertStateExists($newStateId);

        $pdo = $this->pdo();

        try {
            $pdo->beginTransaction();

            $incident = $this->repository->findByIdForUpdate($incidentId);

            if ($incident === null) {
                throw new DomainException('Incident introuvable.');
            }

            $oldStateId = (int) $incident['state_id'];

            $this->repository->updateState($incidentId, $newStateId);

            $this->repository->createLog([
                'old_state_id' => $oldStateId,
                'new_state_id' => $newStateId,
                'action_type' => 'update',
                'comment' => $comment,
                'incident_id' => $incidentId,
                'worker_id' => $actorWorkerId,
            ]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $e;
        }
    }

    public function updateStateTechnicien(
        int $incidentId,
        int $newStateId,
        int $workerId,
        ?string $comment
    ): void {
        $this->updateState($incidentId, [
            'state_id' => $newStateId,
            'comment' => $comment,
        ], $workerId);
    }


    /**
     * Affecte ou réaffecte un incident à un employé.
     *
     * La V2 n'autorise que create/update/delete dans action_type.
     * L'affectation est donc enregistrée comme une action update,
     * avec une mention explicite dans le commentaire.
     */
    public function assign(int $incidentId, array $data, int $actorWorkerId): void
    {
        $assignedWorkerId = $this->positiveInt(
            $data['worker_id'] ?? $data['assigned_worker_id'] ?? null,
            'worker_id'
        );

        $comment = $this->optionalText($data['comment'] ?? null, 'comment');

        $pdo = $this->pdo();

        try {
            $pdo->beginTransaction();

            $incident = $this->repository->findByIdForUpdate($incidentId);

            if ($incident === null) {
                throw new DomainException('Incident introuvable.');
            }

            $hotelId = $this->repository->findHotelId($incidentId);

            if ($hotelId === null) {
                throw new DomainException('Hôtel de l’incident introuvable.');
            }

            if (!$this->repository->findWorkerInHotel($assignedWorkerId, $hotelId)) {
                throw new DomainException(
                    'L’employé sélectionné ne dépend pas de cet hôtel.'
                );
            }

            if ($this->repository->findWorkerHotelId($actorWorkerId) !== $hotelId) {
                throw new DomainException(
                    'Vous ne pouvez pas affecter un incident de cet hôtel.'
                );
            }

            $oldAssignedWorkerId = $incident['assigned_worker_id'] !== null
                ? (int) $incident['assigned_worker_id']
                : null;

            $this->repository->updateAssignedWorker(
                $incidentId,
                $assignedWorkerId
            );

            $actionLabel = $oldAssignedWorkerId === null
                ? 'Affectation'
                : 'Réaffectation';

            $historyComment = $actionLabel . ' à l’employé #' . $assignedWorkerId;

            if ($comment !== null) {
                $historyComment .= ' — ' . $comment;
            }

            $this->repository->createLog([
                'old_state_id' => (int) $incident['state_id'],
                'new_state_id' => (int) $incident['state_id'],
                'action_type' => 'update',
                'comment' => $historyComment,
                'incident_id' => $incidentId,
                'worker_id' => $actorWorkerId,
            ]);

            $pdo->commit();

            // La notification est envoyée uniquement après validation
            // de la transaction et si l'employé affecté a changé.
            if ($oldAssignedWorkerId !== $assignedWorkerId) {
                $this->sendNotification(function () use ($incidentId, $assignedWorkerId): void {
                    $this->notificationService
                        ->createIncidentAssignmentNotification([
                            'incident_id' => $incidentId,
                            'worker_id' => $assignedWorkerId,
                        ]);
                });
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $e;
        }
    }

    /**
     * Suppression physique d'un incident et de ses dépendances.
     *
     * Les FK V2 en RESTRICT imposent de supprimer les photos et les logs
     * avant l'incident. L'historique est donc supprimé avec l'incident.
     */
    public function delete(int $incidentId, int $actorWorkerId): void
    {
        $pdo = $this->pdo();

        try {
            $pdo->beginTransaction();

            $incident = $this->repository->findByIdForUpdate($incidentId);

            if ($incident === null) {
                throw new DomainException('Incident introuvable.');
            }

            $hotelId = $this->repository->findHotelId($incidentId);

            if ($hotelId === null) {
                throw new DomainException('Hôtel de l’incident introuvable.');
            }

            if ($this->repository->findWorkerHotelId($actorWorkerId) !== $hotelId) {
                throw new DomainException(
                    'Vous ne pouvez pas supprimer un incident de cet hôtel.'
                );
            }

            $this->repository->deletePhotosByIncidentId($incidentId);
            $this->repository->deleteLogsByIncidentId($incidentId);
            $this->repository->deleteIncident($incidentId);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $e;
        }
    }

}
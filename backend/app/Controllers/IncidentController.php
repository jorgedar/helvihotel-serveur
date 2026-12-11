<?php

namespace App\Controllers;

use App\Core\Response;
use App\Repositories\IncidentRepository;
use App\Services\IncidentService;
use App\Middleware\AuthMiddleware;
use App\Middleware\AuthorizationMiddleware;
use DomainException;
use Throwable;

/**
 * Reçoit les requêtes HTTP du domaine Incidents et contrôle leur périmètre d'accès.
 */
class IncidentController
{
    public function __construct(
        private IncidentService $service,
        private IncidentRepository $repository
    ) {
    }

    private function authenticatedUser(): array
    {
        return AuthMiddleware::requireAuthenticated();
    }

    private function hotelAccess(array $user, int $hotelId): void
    {
        AuthorizationMiddleware::requireHotelAccess($user, $hotelId);
    }

    private function incidentHotelAccess(array $user, int $incidentId): void
    {
        $hotelId = $this->repository->findHotelId($incidentId);

        if ($hotelId === null) {
            Response::error('Incident introuvable.', 404);
        }

        $this->hotelAccess($user, $hotelId);
    }

    private function roomHotelAccess(array $user, int $roomId): int
    {
        $hotelId = $this->repository->findRoomHotelId($roomId);

        if ($hotelId === null) {
            Response::error('Chambre introuvable.', 404);
        }

        $this->hotelAccess($user, $hotelId);

        return $hotelId;
    }

    private function workerHotelAccess(array $user, int $workerId): int
    {
        $hotelId = $this->repository->findWorkerHotelId($workerId);

        if ($hotelId === null) {
            Response::error('Employé introuvable ou sans hôtel.', 404);
        }

        $this->hotelAccess($user, $hotelId);

        return $hotelId;
    }

    private function execute(callable $callback, string $successMessage): never
    {
        try {
            $data = $callback();

            Response::success($successMessage, $data);
        } catch (DomainException $e) {
            Response::error($e->getMessage(), 400);
        } catch (Throwable $e) {
            error_log('[IncidentController] ' . $e->getMessage());
            Response::error('Une erreur est survenue lors du traitement de l’incident.', 500);
        }
    }

    public function listAll(): never
    {
        $user = $this->authenticatedUser();

        $this->execute(
            fn() => $this->service->listAll(),
            'Liste des incidents récupérée.'
        );
    }

    public function listByHotel(int $hotelId, bool $nested = false): never
    {
        $user = $this->authenticatedUser();
        $this->hotelAccess($user, $hotelId);

        $this->execute(
            fn() => $nested
                ? $this->service->listNestedByHotel($hotelId)
                : $this->service->listByHotel($hotelId),
            'Liste des incidents récupérée.'
        );
    }


    public function listHotelFlat(int $hotelId): never
    {
        $user = $this->authenticatedUser();
        $this->hotelAccess($user, $hotelId);

        $this->execute(
            fn() => $this->service->listByHotel($hotelId),
            'Liste des incidents de l’hôtel récupérée.'
        );
    }


    public function listActiveByHotel(int $hotelId): never
    {
        $user = $this->authenticatedUser();
        $this->hotelAccess($user, $hotelId);

        $this->execute(
            fn() => $this->service->listActiveByHotel($hotelId),
            'Incidents actifs récupérés.'
        );
    }

    public function listByFloor(int $floorId): never
    {
        $user = $this->authenticatedUser();

        $hotelId = $this->repository->findFloorHotelId($floorId);

        if ($hotelId === null) {
            Response::error('Étage introuvable.', 404);
        }

        $this->hotelAccess($user, $hotelId);

        $this->execute(
            fn() => $this->service->listByFloor($floorId),
            'Incidents de l’étage récupérés.'
        );
    }

    public function listByRoom(int $roomId): never
    {
        $user = $this->authenticatedUser();
        $this->roomHotelAccess($user, $roomId);

        $this->execute(
            fn() => $this->service->listByRoom($roomId),
            'Incidents de la chambre récupérés.'
        );
    }

    public function listByWorker(int $workerId): never
    {
        $user = $this->authenticatedUser();
        $this->workerHotelAccess($user, $workerId);

        $this->execute(
            fn() => $this->service->listByWorker($workerId),
            'Incidents de l’employé récupérés.'
        );
    }

    public function details(int $incidentId): never
    {
        $user = $this->authenticatedUser();
        $this->incidentHotelAccess($user, $incidentId);

        $this->execute(
            fn() => $this->service->details($incidentId),
            'Détails de l’incident récupérés.'
        );
    }

    public function listTechnician(int $hotelId): never
    {
        $user = $this->authenticatedUser();
        $this->hotelAccess($user, $hotelId);

        $workerId = (int) $user['worker_id'];

        $this->execute(
            fn() => $this->service->listTechnician($workerId, $hotelId),
            'Incidents du technicien récupérés.'
        );
    }

    public function listTechnicianInProgress(int $hotelId): never
    {
        $user = $this->authenticatedUser();
        $this->hotelAccess($user, $hotelId);

        $workerId = (int) $user['worker_id'];

        $this->execute(
            fn() => $this->service->listByTechnicianInProgress($workerId, $hotelId),
            'Incidents en cours récupérés.'
        );
    }

    public function listGouvernante(int $hotelId): never
    {
        $user = $this->authenticatedUser();
        $this->hotelAccess($user, $hotelId);

        $this->execute(
            fn() => $this->service->listGouvernante($hotelId),
            'Incidents de l’hôtel récupérés.'
        );
    }

    public function listRoomsWorkerPlanning(
        int $hotelId,
        int $workerId,
        string $date
    ): never {
        $user = $this->authenticatedUser();
        $this->hotelAccess($user, $hotelId);

        // Un employé ne peut consulter que les affectations de son hôtel.
        if (!$this->repository->findWorkerInHotel($workerId, $hotelId)) {
            Response::error('Employé introuvable pour cet hôtel.', 404);
        }

        $this->execute(
            fn() => $this->service->listRoomsWorkerPlanning(
                $hotelId,
                $workerId,
                $date
            ),
            'Incidents du planning récupérés.'
        );
    }

    public function create(array $data): never
    {
        $user = $this->authenticatedUser();
        $actorId = (int) $user['worker_id'];

        $roomId = filter_var(
            $data['room_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        if (!$roomId || $roomId <= 0) {
            Response::error('Identifiant de chambre invalide.', 400);
        }

        $hotelId = $this->roomHotelAccess($user, (int) $roomId);

        if ($this->repository->findWorkerHotelId($actorId) !== $hotelId) {
            Response::error('Vous ne pouvez pas créer un incident dans cet hôtel.', 403);
        }

        $this->execute(
            fn() => [
                'id' => $this->service->create($data, $actorId),
            ],
            'Incident créé.'
        );
    }

    public function updateGeneralInfo(int $incidentId, array $data): never
    {
        $user = $this->authenticatedUser();
        $this->incidentHotelAccess($user, $incidentId);

        $this->execute(
            function () use ($incidentId, $data) {
                $this->service->updateGeneralInfo($incidentId, $data);
                return null;
            },
            'Informations de l’incident mises à jour.'
        );
    }

    public function updateRoomAndAssignment(int $incidentId, array $data): never
    {
        $user = $this->authenticatedUser();
        $this->incidentHotelAccess($user, $incidentId);

        $this->execute(
            function () use ($incidentId, $data) {
                $this->service->updateRoomAndAssignment($incidentId, $data);
                return null;
            },
            'Incident mis à jour.'
        );
    }

    public function assign(int $incidentId, array $data): never
    {
        $user = $this->authenticatedUser();
        $this->incidentHotelAccess($user, $incidentId);

        $this->execute(
            function () use ($incidentId, $data, $user) {
                $this->service->assign(
                    $incidentId,
                    $data,
                    (int) $user['worker_id']
                );

                return null;
            },
            'Incident affecté.'
        );
    }

    public function updateState(int $incidentId, array $data): never
    {
        $user = $this->authenticatedUser();
        $this->incidentHotelAccess($user, $incidentId);

        $this->execute(
            function () use ($incidentId, $data, $user) {
                $this->service->updateState(
                    $incidentId,
                    $data,
                    (int) $user['worker_id']
                );

                return null;
            },
            'État de l’incident mis à jour.'
        );
    }

    public function delete(int $incidentId): never
    {
        $user = $this->authenticatedUser();
        $this->incidentHotelAccess($user, $incidentId);

        $this->execute(
            function () use ($incidentId, $user) {
                $this->service->delete($incidentId, (int) $user['worker_id']);
                return null;
            },
            'Incident supprimé.'
        );
    }
}
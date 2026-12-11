<?php
/**
 * Contrôleur de consultation des historiques d'incidents.
 */
namespace App\Controllers;

use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Middleware\AuthorizationMiddleware;
use App\Repositories\IncidentRepository;
use App\Services\LogStateIncidentService;
use DomainException;
use Throwable;

class LogStateIncidentController
{
    public function __construct(
        private LogStateIncidentService $service,
        private IncidentRepository $incidentRepository
    ) {
    }

    private function execute(callable $callback): never
    {
        try {
            $callback();
        } catch (DomainException $e) {
            Response::error($e->getMessage(), 400);
        } catch (Throwable $e) {
            error_log($e->getMessage());

            Response::error(
                "Erreur lors de la récupération de l'historique.",
                500
            );
        }
    }

    public function listLogstateIncidentHotelDate(array $data): never
    {
        $this->execute(function () use ($data): void {
            $user = AuthMiddleware::requireAuthenticated();

            $hotelId = filter_var(
                $data['hotel_id'] ?? null,
                FILTER_VALIDATE_INT
            );

            if ($hotelId === false || $hotelId <= 0) {
                throw new DomainException("Identifiant d'hôtel invalide.");
            }

            AuthorizationMiddleware::requireHotelAccess($user, $hotelId);

            $logs = $this->service->listLogstateIncidentHotelDate($data);

            Response::success(
                "Logs d'incidents trouvés avec succès.",
                $logs
            );
        });
    }

    public function listLogstateIncidentRoomDate(array $data): never
    {
        $this->execute(function () use ($data): void {
            $user = AuthMiddleware::requireAuthenticated();

            $roomId = filter_var(
                $data['room_id'] ?? null,
                FILTER_VALIDATE_INT
            );

            if ($roomId === false || $roomId <= 0) {
                throw new DomainException("Identifiant de chambre invalide.");
            }

            $hotelId = $this->incidentRepository->findRoomHotelId($roomId);

            if ($hotelId === null) {
                throw new DomainException("Chambre introuvable.");
            }

            AuthorizationMiddleware::requireHotelAccess($user, $hotelId);

            $logs = $this->service->listLogstateIncidentRoomDate($data);

            // En V1, une chambre sans historique renvoie une liste vide
            // avec un statut positif.
            Response::success(
                "Logs d'incidents trouvés avec succès.",
                $logs
            );
        });
    }

    public function incidentLogHistory(int $incidentId): never
    {
        $this->execute(function () use ($incidentId): void {
            $user = AuthMiddleware::requireAuthenticated();

            $hotelId = $this->incidentRepository->findHotelId($incidentId);

            if ($hotelId === null) {
                throw new DomainException("Incident introuvable.");
            }

            AuthorizationMiddleware::requireHotelAccess($user, $hotelId);

            $history = $this->service->incidentLogHistory($incidentId);

            Response::success(
                "Historique de l'incident récupéré.",
                $history
            );
        });
    }
}
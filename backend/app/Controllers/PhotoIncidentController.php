<?php
/**
 * Contrôleur des opérations sur les photos d'incidents.
 */
namespace App\Controllers;

use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Middleware\AuthorizationMiddleware;
use App\Repositories\IncidentRepository;
use App\Services\PhotoIncidentService;
use DomainException;
use Throwable;

class PhotoIncidentController
{
    public function __construct(
        private PhotoIncidentService $service,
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
                "Une erreur est survenue lors du traitement des photos.",
                500
            );
        }
    }

    private function authorizeIncident(int $incidentId): array
    {
        $user = AuthMiddleware::requireAuthenticated();

        $hotelId = $this->incidentRepository->findHotelId(
            $incidentId
        );

        if ($hotelId === null) {
            throw new DomainException("Incident introuvable.");
        }

        AuthorizationMiddleware::requireHotelAccess(
            $user,
            $hotelId
        );

        return $user;
    }

    public function upload(int $incidentId, array $files): never
    {
        $this->execute(function () use ($incidentId, $files): void {
            $this->authorizeIncident($incidentId);

            $uploaded = $this->service->upload(
                $incidentId,
                $files
            );

            Response::success(
                "Photos uploadées avec succès.",
                $uploaded
            );
        });
    }

    public function delete(int $photoId): never
    {
        $this->execute(function () use ($photoId): void {
            $photo = $this->service->findPhoto($photoId);

            $incidentId = (int) $photo['incident_id'];

            $this->authorizeIncident($incidentId);

            $this->service->delete($photoId);

            Response::success("Photo supprimée.");
        });
    }
}
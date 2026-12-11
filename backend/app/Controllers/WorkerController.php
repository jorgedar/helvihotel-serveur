<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Response;
use App\Core\Authorization;
use App\Middleware\AuthorizationMiddleware;
use App\Services\WorkerService;
use InvalidArgumentException;
use OutOfBoundsException;
use PDOException;

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - WORKER CONTROLLER
|--------------------------------------------------------------------------
| Traite les opérations HTTP liées aux employés.
| L'entreprise est toujours déterminée depuis la session authentifiée.
*/

final class WorkerController
{
    private WorkerService $workerService;

    /**
     * Initialise le contrôleur avec le service des employés.
     */
    public function __construct(?WorkerService $workerService = null)
    {
        $this->workerService = $workerService
            ?? new WorkerService();
    }

    /**
     * Retourne tous les employés de l'entreprise authentifiée.
     */
    public function list(array $user): never
    {
        try {
            $companyId = $this->getAuthenticatedCompanyId($user);

            $workers = $this->workerService->getWorkersByCompany(
                $companyId
            );

            Response::success(
                'Liste des employés récupérée.',
                ['workers' => $workers]
            );

        } catch (InvalidArgumentException $exception) {
            Response::error($exception->getMessage(), 400);
        } catch (PDOException $exception) {
            Response::error('Erreur lors de la récupération des employés.', 500);
        }
    }

    /**
     * Retourne les employés d'un hôtel regroupés par rôle.
     */
    public function listByHotel(array $user, int $hotelId): never
    {
        try {
            $companyId = $this->getAuthenticatedCompanyId($user);

            $workers = $this->workerService->getWorkersByHotel(
                $hotelId,
                $companyId
            );

            Response::success(
                'Liste des employés de l’hôtel récupérée.',
                ['workers' => $workers]
            );

        } catch (InvalidArgumentException $exception) {
            Response::error($exception->getMessage(), 400);
        } catch (OutOfBoundsException $exception) {
            Response::error($exception->getMessage(), 404);
        } catch (PDOException $exception) {
            Response::error('Erreur lors de la récupération des employés.', 500);
        }
    }

    /**
     * Retourne les employés de l'entreprise organisés par hôtel.
     */
    public function listByCompany(array $user): never
    {
        try {
            $companyId = $this->getAuthenticatedCompanyId($user);

            $result = $this->workerService->getWorkersGroupedByCompany(
                $companyId
            );

            Response::success(
                'Employés de l’entreprise récupérés.',
                $result
            );

        } catch (InvalidArgumentException $exception) {
            Response::error($exception->getMessage(), 400);
        } catch (OutOfBoundsException $exception) {
            Response::error($exception->getMessage(), 404);
        } catch (PDOException $exception) {
            Response::error('Erreur lors de la récupération des employés.', 500);
        }
    }

    /**
     * Retourne les employés regroupés par hôtel.
     */
    public function listGroupedByHotel(array $user): never
    {
        try {
            $companyId = $this->getAuthenticatedCompanyId($user);

            $workers = $this->workerService->getWorkersGroupedByHotel(
                $companyId
            );

            Response::success(
                'Employés regroupés par hôtel récupérés.',
                ['hotels' => $workers]
            );

        } catch (InvalidArgumentException $exception) {
            Response::error($exception->getMessage(), 400);
        } catch (PDOException $exception) {
            Response::error('Erreur lors de la récupération des employés.', 500);
        }
    }

    /**
     * Retourne les détails d'un employé.
     */
    public function details(array $user, int $workerId): never
    {
        try {
            $companyId = $this->getAuthenticatedCompanyId($user);

            $worker = $this->workerService->getWorker($workerId, $companyId);

            // Une Gouvernante ne peut consulter que les employés de son hôtel.
            if ((int) $user['type_worker_id'] !== Authorization::ROLE_ADMIN) {
                if (empty($worker['hotel_id'])) {
                    Response::error('Accès non autorisé à cet employé.', 403);
                }

                AuthorizationMiddleware::requireHotelAccess(
                    $user,
                    (int) $worker['hotel_id']
                );
            }

            Response::success(
                'Détails de l’employé récupérés avec succès.',
                ['worker' => $worker]
            );

        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 400);
        } catch (OutOfBoundsException $e) {
            Response::error($e->getMessage(), 404);
        } catch (PDOException $e) {
            Response::error('Erreur lors de la récupération de l’employé.', 500);
        }
    }

    /**
     * Retourne les femmes de chambre d'un hôtel.
     */
    public function listStaffByHotel(array $user, int $hotelId): never
    {
        try {
            $companyId = $this->getAuthenticatedCompanyId($user);

            $workers = $this->workerService->getStaffByHotel(
                $hotelId,
                $companyId
            );

            if ($workers === []) {
                Response::error(
                    'Aucun employé de type femme de chambre dans cet hôtel.',
                    404
                );
            }

            Response::success(
                'Liste du personnel récupérée.',
                ['workers' => $workers]
            );

        } catch (InvalidArgumentException $exception) {
            Response::error($exception->getMessage(), 400);
        } catch (OutOfBoundsException $exception) {
            Response::error($exception->getMessage(), 404);
        } catch (PDOException $exception) {
            Response::error('Erreur lors de la récupération du personnel.', 500);
        }
    }

    /**
     * Retourne les statistiques du planning d'un hôtel à une date donnée.
     */
    public function planningStats(
        array $user,
        int $hotelId,
        string $date
    ): never {
        try {
            $companyId = $this->getAuthenticatedCompanyId($user);

            $stats = $this->workerService->getPlanningStatsByHotel(
                $hotelId,
                $companyId,
                $date
            );

            Response::success(
                'Statistiques du planning récupérées.',
                $stats
            );

        } catch (InvalidArgumentException $exception) {
            Response::error($exception->getMessage(), 400);
        } catch (OutOfBoundsException $exception) {
            Response::error($exception->getMessage(), 404);
        } catch (PDOException $exception) {
            Response::error('Erreur lors du calcul des statistiques.', 500);
        }
    }

    /**
     * Crée un employé et son compte utilisateur.
     */
    public function create(array $user, array $data): never
    {
        try {
            $companyId = $this->getAuthenticatedCompanyId($user);

            $worker = $this->workerService->createWorker(
                $companyId,
                $data
            );

            Response::success(
                'Employé créé.',
                ['worker' => $worker],
                201
            );

        } catch (InvalidArgumentException $exception) {
            Response::error($exception->getMessage(), 400);
        } catch (PDOException $exception) {
            // Une contrainte SQL peut notamment signaler un identifiant
            // utilisateur déjà utilisé ou une dépendance incompatible.
            Response::error(
                'Création impossible. Vérifiez l’identifiant utilisateur et les données transmises.',
                409
            );
        }
    }

    /**
     * Modifie les informations professionnelles d'un employé.
     */
    public function update(
        array $user,
        int $workerId,
        array $data
    ): never {
        try {
            $companyId = $this->getAuthenticatedCompanyId($user);

            $worker = $this->workerService->updateWorker(
                $workerId,
                $companyId,
                $data
            );

            Response::success(
                'Informations de l’employé modifiées.',
                ['worker' => $worker]
            );

        } catch (InvalidArgumentException $exception) {
            Response::error($exception->getMessage(), 400);
        } catch (OutOfBoundsException $exception) {
            Response::error($exception->getMessage(), 404);
        } catch (PDOException $exception) {
            Response::error(
                'Modification impossible. Vérifiez les données transmises.',
                409
            );
        }
    }

    /**
     * Supprime un employé et son compte utilisateur associé.
     */
    public function delete(array $user, int $workerId): never
    {
        try {
            $companyId = $this->getAuthenticatedCompanyId($user);

            $this->workerService->deleteWorker(
                $workerId,
                $companyId
            );

            Response::success(
                'Employé et compte utilisateur supprimés.'
            );

        } catch (InvalidArgumentException $exception) {
            Response::error($exception->getMessage(), 400);
        } catch (OutOfBoundsException $exception) {
            Response::error($exception->getMessage(), 404);
        } catch (PDOException $exception) {
            Response::error(
                'Suppression impossible : cet employé possède encore des données liées ou un historique.',
                409
            );
        }
    }

    /**
     * Récupère et vérifie le company_id de l'utilisateur authentifié.
     */
    private function getAuthenticatedCompanyId(array $user): int
    {
        $companyId = filter_var(
            $user['company_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        if ($companyId === false || $companyId <= 0) {
            throw new InvalidArgumentException(
                'Entreprise associée à l’utilisateur invalide.'
            );
        }

        return $companyId;
    }
}

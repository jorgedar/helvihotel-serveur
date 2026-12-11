<?php
/**
 * Contrôleur des endpoints de gestion des états d'incidents.
 */
namespace App\Controllers;

use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Services\StateIncidentService;
use DomainException;
use PDOException;
use Throwable;

class StateIncidentController
{
    public function __construct(
        private StateIncidentService $service
    ) {
    }

    private function execute(callable $callback): never
    {
        try {
            AuthMiddleware::requireAuthenticated();
            $callback();
        } catch (DomainException $e) {
            Response::error($e->getMessage(), 400);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                Response::error(
                    "Cette opération est impossible : l'état existe déjà ou est encore utilisé par un incident ou un historique.",
                    409
                );
            }

            error_log($e->getMessage());
            Response::error(
                "Erreur lors de l'accès aux états d'incidents.",
                500
            );
        } catch (Throwable $e) {
            error_log($e->getMessage());
            Response::error("Une erreur est survenue.", 500);
        }
    }

    public function list(): never
    {
        $this->execute(function (): void {
            $states = $this->service->list();

            Response::success(
                empty($states)
                    ? "Aucun état d'incident."
                    : "Liste des états d'incidents.",
                $states
            );
        });
    }

    public function details(int $id): never
    {
        $this->execute(function () use ($id): void {
            $state = $this->service->details($id);

            Response::success("État d'incident récupéré.", $state);
        });
    }

    public function create(array $data): never
    {
        $this->execute(function () use ($data): void {
            $state = $this->service->create($data);

            Response::success("État d'incident créé.", $state, 201);
        });
    }

    public function update(array $data): never
    {
        $this->execute(function () use ($data): void {
            $state = $this->service->update($data);

            Response::success("État d'incident modifié.", $state);
        });
    }

    public function delete(array $data): never
    {
        $this->execute(function () use ($data): void {
            $this->service->delete($data);

            Response::success("État d'incident supprimé.");
        });
    }
}

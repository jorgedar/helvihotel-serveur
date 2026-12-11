<?php
/**
 * Contrôleur des endpoints de gestion des types d'incidents.
 */
namespace App\Controllers;

use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Services\TypeIncidentService;
use DomainException;
use PDOException;
use Throwable;

class TypeIncidentController
{
    public function __construct(
        private TypeIncidentService $service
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
                    "Cette opération est impossible : le type existe déjà ou est encore utilisé par un incident.",
                    409
                );
            }

            error_log($e->getMessage());
            Response::error("Erreur lors de l'accès aux types d'incidents.", 500);
        } catch (Throwable $e) {
            error_log($e->getMessage());
            Response::error("Une erreur est survenue.", 500);
        }
    }

    public function list(): never
    {
        $this->execute(function (): void {
            $types = $this->service->list();

            Response::success(
                empty($types) ? "Aucun type d'incident." : "Liste des types d'incidents.",
                $types
            );
        });
    }

    public function details(int $id): never
    {
        $this->execute(function () use ($id): void {
            $type = $this->service->details($id);
            Response::success("Type d'incident récupéré.", $type);
        });
    }

    public function create(array $data): never
    {
        $this->execute(function () use ($data): void {
            $type = $this->service->create($data);
            Response::success("Type d'incident créé.", $type, 201);
        });
    }

    public function update(array $data): never
    {
        $this->execute(function () use ($data): void {
            $type = $this->service->update($data);
            Response::success("Type d'incident modifié.", $type);
        });
    }

    public function delete(array $data): never
    {
        $this->execute(function () use ($data): void {
            $this->service->delete($data);
            Response::success("Type d'incident supprimé.");
        });
    }
}
<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Response;
use App\Services\TypeWorkerService;
use PDOException;

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - TYPE WORKER CONTROLLER
|--------------------------------------------------------------------------
| Gère les requêtes HTTP liées aux types de travailleurs.
*/

final class TypeWorkerController
{
    private TypeWorkerService $typeWorkerService;

    /**
     * Initialise le Service.
     */
    public function __construct(
        ?TypeWorkerService $typeWorkerService = null
    ) {
        $this->typeWorkerService = $typeWorkerService
            ?? new TypeWorkerService();
    }

    /**
     * Retourne la liste des types de travailleurs.
     */
    public function list(): never
    {
        try {
            $typesworker = $this->typeWorkerService->getAll();

            Response::success(
                'Types de travailleurs récupérés avec succès.',
                [
                    'typesworker' => $typesworker,
                ]
            );
        } catch (PDOException $exception) {
            Response::error(
                'Erreur lors de la récupération des types de travailleurs.',
                500
            );
        }
    }
}

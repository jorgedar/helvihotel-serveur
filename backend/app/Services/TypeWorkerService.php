<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\TypeWorkerRepository;

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - TYPE WORKER SERVICE
|--------------------------------------------------------------------------
| Gère la consultation des types de travailleurs.
*/

final class TypeWorkerService
{
    private TypeWorkerRepository $typeWorkerRepository;

    /**
     * Initialise le Repository.
     */
    public function __construct(
        ?TypeWorkerRepository $typeWorkerRepository = null
    ) {
        $this->typeWorkerRepository = $typeWorkerRepository
            ?? new TypeWorkerRepository();
    }

    /**
     * Récupère la liste des types de travailleurs.
     */
    public function getAll(): array
    {
        return $this->typeWorkerRepository->findAll();
    }
}

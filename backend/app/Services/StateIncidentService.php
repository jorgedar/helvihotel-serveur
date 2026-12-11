<?php
/**
 * Règles métier de gestion des états d'incidents.
 */
namespace App\Services;

use App\Repositories\StateIncidentRepository;
use DomainException;

class StateIncidentService
{
    public function __construct(
        private StateIncidentRepository $repository
    ) {
    }

    public function list(): array
    {
        return $this->repository->findAll();
    }

    public function details(int $id): array
    {
        $this->validateId($id);

        $state = $this->repository->findById($id);

        if ($state === null) {
            throw new DomainException("État d'incident introuvable.");
        }

        return $state;
    }

    public function create(array $data): array
    {
        $name = $this->validateName($data['name'] ?? null);

        $id = $this->repository->create($name);

        return $this->details($id);
    }

    public function update(array $data): array
    {
        $id = $this->validateId($data['id'] ?? null);
        $name = $this->validateName($data['name'] ?? null);

        if ($this->repository->findById($id) === null) {
            throw new DomainException("État d'incident introuvable.");
        }

        $this->repository->update($id, $name);

        return $this->details($id);
    }

    public function delete(array $data): void
    {
        $id = $this->validateId($data['id'] ?? null);

        if ($this->repository->findById($id) === null) {
            throw new DomainException("État d'incident introuvable.");
        }

        $this->repository->delete($id);
    }

    private function validateId(mixed $value): int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT);

        if ($id === false || $id <= 0) {
            throw new DomainException("Identifiant invalide.");
        }

        return $id;
    }

    private function validateName(mixed $value): string
    {
        if (!is_string($value)) {
            throw new DomainException("Le nom de l'état est obligatoire.");
        }

        $name = trim($value);

        if ($name === '') {
            throw new DomainException("Le nom de l'état est obligatoire.");
        }

        if (mb_strlen($name) > 50) {
            throw new DomainException(
                "Le nom de l'état ne peut pas dépasser 50 caractères."
            );
        }

        return $name;
    }
}
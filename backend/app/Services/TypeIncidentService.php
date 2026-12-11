<?php
/**
 * Règles métier de gestion des types d'incidents.
 */
namespace App\Services;

use App\Repositories\TypeIncidentRepository;
use DomainException;

class TypeIncidentService
{
    public function __construct(
        private TypeIncidentRepository $repository
    ) {
    }

    public function list(): array
    {
        return $this->repository->findAll();
    }

    public function details(int $id): array
    {
        $this->validateId($id);

        $type = $this->repository->findById($id);

        if ($type === null) {
            throw new DomainException("Type d'incident introuvable.");
        }

        return $type;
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
            throw new DomainException("Type d'incident introuvable.");
        }

        $this->repository->update($id, $name);

        return $this->details($id);
    }

    public function delete(array $data): void
    {
        $id = $this->validateId($data['id'] ?? null);

        if ($this->repository->findById($id) === null) {
            throw new DomainException("Type d'incident introuvable.");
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
            throw new DomainException("Le nom du type est obligatoire.");
        }

        $name = trim($value);

        if ($name === '') {
            throw new DomainException("Le nom du type est obligatoire.");
        }

        if (mb_strlen($name) > 100) {
            throw new DomainException(
                "Le nom du type ne peut pas dépasser 100 caractères."
            );
        }

        return $name;
    }
}
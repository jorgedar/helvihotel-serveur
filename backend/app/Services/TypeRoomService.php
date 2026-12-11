<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\TypeRoomRepository;
use DomainException;
use InvalidArgumentException;
use PDOException;
use RuntimeException;

final class TypeRoomService
{
    private TypeRoomRepository $repository;

    public function __construct(
        ?TypeRoomRepository $repository = null
    ) {
        $this->repository = $repository
            ?? new TypeRoomRepository();
    }

    /**
     * Retourne la liste des types de chambre.
     */
    public function getAll(): array
    {
        return $this->repository->findAll();
    }

    /**
     * Retourne le détail d'un type de chambre.
     */
    public function getById(int $id): array
    {
        if ($id <= 0) {
            throw new InvalidArgumentException(
                'Identifiant de type de chambre invalide.'
            );
        }

        $typeRoom = $this->repository->findById($id);

        if ($typeRoom === null) {
            throw new RuntimeException(
                'Type de chambre introuvable.'
            );
        }

        return $typeRoom;
    }

    /**
     * Crée un type de chambre.
     */
    public function create(string $name): int
    {
        $name = $this->validateName($name);

        if ($this->repository->nameExists($name)) {
            throw new DomainException(
                'Un type de chambre portant ce nom existe déjà.'
            );
        }

        try {
            return $this->repository->create($name);
        } catch (PDOException $e) {
            if ($this->isUniqueConstraintViolation($e)) {
                throw new DomainException(
                    'Un type de chambre portant ce nom existe déjà.',
                    0,
                    $e
                );
            }

            throw $e;
        }
    }

    /**
     * Modifie un type de chambre.
     */
    public function update(int $id, string $name): void
    {
        if ($id <= 0) {
            throw new InvalidArgumentException(
                'Identifiant de type de chambre invalide.'
            );
        }

        $name = $this->validateName($name);

        if ($this->repository->findById($id) === null) {
            throw new RuntimeException(
                'Type de chambre introuvable.'
            );
        }

        if ($this->repository->nameExists($name, $id)) {
            throw new DomainException(
                'Un autre type de chambre porte déjà ce nom.'
            );
        }

        try {
            $this->repository->update($id, $name);
        } catch (PDOException $e) {
            if ($this->isUniqueConstraintViolation($e)) {
                throw new DomainException(
                    'Un autre type de chambre porte déjà ce nom.',
                    0,
                    $e
                );
            }

            throw $e;
        }
    }

    /**
     * Supprime un type de chambre.
     */
    public function delete(int $id): void
    {
        if ($id <= 0) {
            throw new InvalidArgumentException(
                'Identifiant de type de chambre invalide.'
            );
        }

        if ($this->repository->findById($id) === null) {
            throw new RuntimeException(
                'Type de chambre introuvable.'
            );
        }

        try {
            $deleted = $this->repository->delete($id);

            if (!$deleted) {
                throw new RuntimeException(
                    'La suppression du type de chambre a échoué.'
                );
            }
        } catch (PDOException $e) {
            if ($this->isForeignKeyConstraintViolation($e)) {
                throw new DomainException(
                    'Impossible de supprimer ce type de chambre : il est utilisé par une ou plusieurs chambres.',
                    0,
                    $e
                );
            }

            throw $e;
        }
    }

    /**
     * Vérifie et normalise le nom.
     */
    private function validateName(string $name): string
    {
        $name = trim($name);

        if ($name === '') {
            throw new InvalidArgumentException(
                'Le nom du type de chambre est obligatoire.'
            );
        }

        if (mb_strlen($name, 'UTF-8') > 100) {
            throw new InvalidArgumentException(
                'Le nom du type de chambre ne peut pas dépasser 100 caractères.'
            );
        }

        return $name;
    }

    /**
     * Identifie une violation de la contrainte UNIQUE.
     */
    private function isUniqueConstraintViolation(
        PDOException $e
    ): bool {
        return $e->getCode() === '23000'
            && (int) ($e->errorInfo[1] ?? 0) === 1062;
    }

    /**
     * Identifie une violation de clé étrangère lors d'une suppression.
     */
    private function isForeignKeyConstraintViolation(
        PDOException $e
    ): bool {
        return $e->getCode() === '23000'
            && (int) ($e->errorInfo[1] ?? 0) === 1451;
    }
}
<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\StateRoomRepository;
use DomainException;
use InvalidArgumentException;
use PDOException;
use RuntimeException;

final class StateRoomService
{
    private StateRoomRepository $repository;

    public function __construct(
        ?StateRoomRepository $repository = null
    ) {
        $this->repository = $repository
            ?? new StateRoomRepository();
    }

    /**
     * Retourne la liste des états.
     */
    public function getAll(): array
    {
        return $this->repository->findAll();
    }

    /**
     * Retourne le détail d'un état.
     */
    public function getById(int $id): array
    {
        if ($id <= 0) {
            throw new InvalidArgumentException(
                'Identifiant d’état invalide.'
            );
        }

        $stateRoom = $this->repository->findById($id);

        if ($stateRoom === null) {
            throw new RuntimeException(
                'État de chambre introuvable.'
            );
        }

        return $stateRoom;
    }

    /**
     * Crée un état de chambre.
     */
    public function create(string $name): int
    {
        $name = $this->validateName($name);

        if ($this->repository->nameExists($name)) {
            throw new DomainException(
                'Un état de chambre portant ce nom existe déjà.'
            );
        }

        try {
            return $this->repository->create($name);
        } catch (PDOException $e) {
            if ($this->isUniqueConstraintViolation($e)) {
                throw new DomainException(
                    'Un état de chambre portant ce nom existe déjà.',
                    0,
                    $e
                );
            }

            throw $e;
        }
    }

    /**
     * Modifie un état de chambre.
     */
    public function update(int $id, string $name): void
    {
        if ($id <= 0) {
            throw new InvalidArgumentException(
                'Identifiant d’état invalide.'
            );
        }

        $name = $this->validateName($name);

        if ($this->repository->findById($id) === null) {
            throw new RuntimeException(
                'État de chambre introuvable.'
            );
        }

        if ($this->repository->nameExists($name, $id)) {
            throw new DomainException(
                'Un autre état de chambre porte déjà ce nom.'
            );
        }

        try {
            $this->repository->update($id, $name);
        } catch (PDOException $e) {
            if ($this->isUniqueConstraintViolation($e)) {
                throw new DomainException(
                    'Un autre état de chambre porte déjà ce nom.',
                    0,
                    $e
                );
            }

            throw $e;
        }
    }

    /**
     * Supprime un état de chambre.
     */
    public function delete(int $id): void
    {
        if ($id <= 0) {
            throw new InvalidArgumentException(
                'Identifiant d’état invalide.'
            );
        }

        if ($this->repository->findById($id) === null) {
            throw new RuntimeException(
                'État de chambre introuvable.'
            );
        }

        try {
            $deleted = $this->repository->delete($id);

            if (!$deleted) {
                throw new RuntimeException(
                    'La suppression de l’état a échoué.'
                );
            }
        } catch (PDOException $e) {
            if ($this->isForeignKeyConstraintViolation($e)) {
                throw new DomainException(
                    'Impossible de supprimer cet état : il est utilisé par une ou plusieurs chambres.',
                    0,
                    $e
                );
            }

            throw $e;
        }
    }

    /**
     * Vérifie et normalise le nom d'un état.
     */
    private function validateName(string $name): string
    {
        $name = trim($name);

        if ($name === '') {
            throw new InvalidArgumentException(
                'Le nom de l’état est obligatoire.'
            );
        }

        if (mb_strlen($name, 'UTF-8') > 50) {
            throw new InvalidArgumentException(
                'Le nom de l’état ne peut pas dépasser 50 caractères.'
            );
        }

        return $name;
    }

    private function isUniqueConstraintViolation(
        PDOException $e
    ): bool {
        return $e->getCode() === '23000'
            && str_contains(
                strtolower($e->getMessage()),
                'uq_statesroom_name'
            );
    }

    private function isForeignKeyConstraintViolation(
        PDOException $e
    ): bool {
        return $e->getCode() === '23000';
    }
}
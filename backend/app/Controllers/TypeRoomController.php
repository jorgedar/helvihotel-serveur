<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Response;
use App\Services\TypeRoomService;
use DomainException;
use InvalidArgumentException;
use PDOException;
use RuntimeException;

final class TypeRoomController
{
    private TypeRoomService $service;

    public function __construct(
        ?TypeRoomService $service = null
    ) {
        $this->service = $service ?? new TypeRoomService();
    }

    /**
     * Liste des types de chambre.
     */
    public function list(): never
    {
        try {
            $typesRoom = $this->service->getAll();

            Response::success(
                'Liste des types de chambre récupérée avec succès.',
                [
                    'typesroom' => $typesRoom,
                ]
            );
        } catch (PDOException $e) {
            Response::error(
                'Impossible de récupérer les types de chambre.',
                500
            );
        }
    }

    /**
     * Détail d'un type de chambre.
     */
    public function details(int $id): never
    {
        try {
            $typeRoom = $this->service->getById($id);

            Response::success(
                'Type de chambre récupéré avec succès.',
                [
                    'typeroom' => $typeRoom,
                ]
            );
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 422);
        } catch (RuntimeException $e) {
            Response::error($e->getMessage(), 404);
        } catch (PDOException $e) {
            Response::error(
                'Impossible de récupérer ce type de chambre.',
                500
            );
        }
    }

    /**
     * Création d'un type de chambre.
     */
    public function create(string $name): never
    {
        try {
            $id = $this->service->create($name);

            Response::success(
                'Type de chambre créé avec succès.',
                [
                    'id' => $id,
                    'name' => trim($name),
                ],
                201
            );
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 422);
        } catch (DomainException $e) {
            Response::error($e->getMessage(), 409);
        } catch (PDOException $e) {
            Response::error(
                'Impossible de créer ce type de chambre.',
                500
            );
        }
    }

    /**
     * Modification d'un type de chambre.
     */
    public function update(int $id, string $name): never
    {
        try {
            $this->service->update($id, $name);

            Response::success(
                'Type de chambre modifié avec succès.',
                [
                    'id' => $id,
                    'name' => trim($name),
                ]
            );
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 422);
        } catch (DomainException $e) {
            Response::error($e->getMessage(), 409);
        } catch (RuntimeException $e) {
            Response::error($e->getMessage(), 404);
        } catch (PDOException $e) {
            Response::error(
                'Impossible de modifier ce type de chambre.',
                500
            );
        }
    }

    /**
     * Suppression d'un type de chambre.
     */
    public function delete(int $id): never
    {
        try {
            $this->service->delete($id);

            Response::success(
                'Type de chambre supprimé avec succès.'
            );
        } catch (DomainException $e) {
            Response::error($e->getMessage(), 409);
        } catch (RuntimeException $e) {
            Response::error($e->getMessage(), 404);
        } catch (PDOException $e) {
            Response::error(
                'Impossible de supprimer ce type de chambre.',
                500
            );
        }
    }
}
<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Response;
use App\Services\StateRoomService;
use DomainException;
use InvalidArgumentException;
use PDOException;
use RuntimeException;

final class StateRoomController
{
    private StateRoomService $service;

    public function __construct(
        ?StateRoomService $service = null
    ) {
        $this->service = $service ?? new StateRoomService();
    }

    /**
     * Liste des états de chambre.
     */
    public function list(): never
    {
        try {
            $statesRoom = $this->service->getAll();

            Response::success(
                'Liste des états de chambre récupérée avec succès.',
                [
                    'statesroom' => $statesRoom,
                ]
            );
        } catch (PDOException $e) {
            Response::error(
                'Impossible de récupérer les états de chambre.',
                500
            );
        }
    }

    /**
     * Détail d'un état de chambre.
     */
    public function details(int $id): never
    {
        try {
            $stateRoom = $this->service->getById($id);

            Response::success(
                'État de chambre récupéré avec succès.',
                [
                    'stateroom' => $stateRoom,
                ]
            );
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 422);
        } catch (RuntimeException $e) {
            Response::error($e->getMessage(), 404);
        } catch (PDOException $e) {
            Response::error(
                'Impossible de récupérer cet état de chambre.',
                500
            );
        }
    }

    /**
     * Création d'un état de chambre.
     */
    public function create(string $name): never
    {
        try {
            $id = $this->service->create($name);

            Response::success(
                'État de chambre créé avec succès.',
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
                'Impossible de créer cet état de chambre.',
                500
            );
        }
    }

    /**
     * Modification d'un état de chambre.
     */
    public function update(int $id, string $name): never
    {
        try {
            $this->service->update($id, $name);

            Response::success(
                'État de chambre modifié avec succès.',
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
                'Impossible de modifier cet état de chambre.',
                500
            );
        }
    }

    /**
     * Suppression d'un état de chambre.
     */
    public function delete(int $id): never
    {
        try {
            $this->service->delete($id);

            Response::success(
                'État de chambre supprimé avec succès.'
            );
        } catch (DomainException $e) {
            Response::error($e->getMessage(), 409);
        } catch (RuntimeException $e) {
            Response::error($e->getMessage(), 404);
        } catch (PDOException $e) {
            Response::error(
                'Impossible de supprimer cet état de chambre.',
                500
            );
        }
    }
}
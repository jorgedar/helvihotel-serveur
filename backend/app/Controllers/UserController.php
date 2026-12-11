<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\UserService;
use App\Core\Response;
use App\Core\Auth;
use InvalidArgumentException;
use OutOfBoundsException;
use PDOException;
use Throwable;

final class UserController
{
    private UserService $userService;

    public function __construct()
    {
        $this->userService = new UserService();
    }

    /**
     * Modifie le username d'un employé.
     */
    public function updateUsername(
        array $user,
        int $workerId,
        string $username
    ): never {
        try {
            $companyId = (int) ($user['company_id'] ?? 0);

            $this->userService->updateUsername(
                $workerId,
                $companyId,
                $username
            );

            Response::success(
                'Username mis à jour avec succès.'
            );

        } catch (InvalidArgumentException $exception) {
            Response::error($exception->getMessage(), 400);
        } catch (OutOfBoundsException $exception) {
            Response::error($exception->getMessage(), 404);
        } catch (PDOException $exception) {
            Response::error(
                'Impossible de modifier le username.',
                409
            );
        } catch (Throwable $exception) {
            Response::error(
                'Une erreur est survenue lors de la modification du username.',
                500
            );
        }
    }

    /**
     * Modifie le mot de passe d'un employé.
     */
    public function updatePassword(
        array $user,
        int $workerId,
        ?string $currentPassword,
        string $newPassword
    ): never {
        try {
            $companyId = (int) ($user['company_id'] ?? 0);
            $authenticatedWorkerId = (int) ($user['worker_id'] ?? 0);
    
            $token = Auth::getBearerToken();
    
            if ($token === null) {
                Response::error(
                    'Session d’authentification invalide.',
                    401
                );
            }
    
            $currentTokenHash = Auth::hashToken($token);
    
            $this->userService->updatePassword(
                $workerId,
                $companyId,
                $currentPassword,
                $newPassword,
                $authenticatedWorkerId,
                $currentTokenHash
            );
    
            Response::success(
                'Mot de passe mis à jour avec succès.'
            );
    
        } catch (InvalidArgumentException $exception) {
            Response::error($exception->getMessage(), 400);
        } catch (OutOfBoundsException $exception) {
            Response::error($exception->getMessage(), 404);
        } catch (PDOException $exception) {
            Response::error(
                'Impossible de modifier le mot de passe.',
                500
            );
        } catch (Throwable $exception) {
            Response::error(
                'Une erreur est survenue lors de la modification du mot de passe.',
                500
            );
        }
    }

    /**
     * Ajoute ou remplace la photo de profil de l'utilisateur connecté.
     */
    public function uploadPhoto(
        array $user,
        array $file
    ): never {
        try {
            $workerId = (int) ($user['worker_id'] ?? 0);
            $companyId = (int) ($user['company_id'] ?? 0);

            $result = $this->userService->uploadProfilePhoto(
                $workerId,
                $companyId,
                $file
            );

            Response::success(
                'Photo de profil mise à jour avec succès.',
                $result
            );

        } catch (InvalidArgumentException $exception) {
            Response::error($exception->getMessage(), 400);
        } catch (OutOfBoundsException $exception) {
            Response::error($exception->getMessage(), 404);
        } catch (PDOException $exception) {
            Response::error(
                'Impossible d’enregistrer la photo dans la base de données.',
                500
            );
        } catch (Throwable $exception) {
            Response::error(
                'Une erreur est survenue lors de l’upload de la photo.',
                500
            );
        }
    }
}
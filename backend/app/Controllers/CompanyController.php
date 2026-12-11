<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Response;
use App\Services\CompanyService;
use InvalidArgumentException;
use OutOfBoundsException;

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - COMPANY CONTROLLER
|--------------------------------------------------------------------------
| Traite les opérations HTTP liées aux entreprises.
| Les opérations utilisent exclusivement le company_id de l'utilisateur
| authentifié transmis par les endpoints.
*/

final class CompanyController
{
    private CompanyService $companyService;

    /**
     * Initialise le contrôleur avec le service des entreprises.
     */
    public function __construct(?CompanyService $companyService = null)
    {
        $this->companyService = $companyService
            ?? new CompanyService();
    }

    /**
     * Retourne les informations de l'entreprise de l'utilisateur connecté.
     */
    public function me(array $user): never
    {
        try {
            $companyId = $this->getAuthenticatedCompanyId($user);

            $company = $this->companyService->getCompany($companyId);

            Response::success(
                'Informations de l’entreprise récupérées.',
                [
                    'company' => $company,
                ]
            );

        } catch (InvalidArgumentException $exception) {
            Response::error(
                $exception->getMessage(),
                400
            );

        } catch (OutOfBoundsException $exception) {
            Response::error(
                $exception->getMessage(),
                404
            );
        }
    }

    /**
     * Modifie les informations de l'entreprise de l'utilisateur connecté.
     */
    public function updateMe(array $user, array $data): never
    {
        try {
            $companyId = $this->getAuthenticatedCompanyId($user);

            $company = $this->companyService->updateCompany(
                $companyId,
                $data
            );

            Response::success(
                'Informations de l’entreprise modifiées.',
                [
                    'company' => $company,
                ]
            );

        } catch (InvalidArgumentException $exception) {
            Response::error(
                $exception->getMessage(),
                400
            );

        } catch (OutOfBoundsException $exception) {
            Response::error(
                $exception->getMessage(),
                404
            );
        }
    }

    /**
     * Récupère et vérifie le company_id de l'utilisateur authentifié.
     */
    private function getAuthenticatedCompanyId(array $user): int
    {
        $companyId = filter_var(
            $user['company_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        if ($companyId === false || $companyId <= 0) {
            throw new InvalidArgumentException(
                'Entreprise associée à l’utilisateur invalide.'
            );
        }

        return $companyId;
    }
}

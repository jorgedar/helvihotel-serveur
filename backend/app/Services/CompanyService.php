<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\CompanyRepository;
use InvalidArgumentException;
use OutOfBoundsException;

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - COMPANY SERVICE
|--------------------------------------------------------------------------
| Gère les règles métier liées aux entreprises.
| Chaque opération est limitée à l'entreprise de l'utilisateur connecté.
*/

final class CompanyService
{
    private CompanyRepository $companyRepository;

    /**
     * Initialise le service avec le repository des entreprises.
     */
    public function __construct(?CompanyRepository $companyRepository = null)
    {
        $this->companyRepository = $companyRepository
            ?? new CompanyRepository();
    }

    /**
     * Retourne les informations d'une entreprise.
     *
     * @throws InvalidArgumentException Si l'identifiant est invalide.
     * @throws OutOfBoundsException Si l'entreprise n'existe pas.
     */
    public function getCompany(int $companyId): array
    {
        if ($companyId <= 0) {
            throw new InvalidArgumentException(
                'Identifiant entreprise invalide.'
            );
        }

        $company = $this->companyRepository->findById($companyId);

        if ($company === null) {
            throw new OutOfBoundsException(
                'Entreprise introuvable.'
            );
        }

        return $company;
    }

    /**
     * Modifie les informations autorisées d'une entreprise.
     *
     * Seuls les champs transmis et autorisés sont modifiés.
     * Les champs facultatifs peuvent recevoir null ou une chaîne vide.
     *
     * @throws InvalidArgumentException Si les données sont invalides.
     * @throws OutOfBoundsException Si l'entreprise n'existe pas.
     */
    public function updateCompany(int $companyId, array $data): array
    {
        // Vérifie que l'entreprise existe avant toute modification.
        $this->getCompany($companyId);

        $validatedData = $this->validateUpdateData($data);

        $this->companyRepository->updateById(
            $companyId,
            $validatedData
        );

        // Retourne les informations actualisées.
        return $this->getCompany($companyId);
    }

    /**
     * Vérifie et normalise les champs modifiables d'une entreprise.
     */
    private function validateUpdateData(array $data): array
    {
        $fieldLimits = [
            'name'    => 255,
            'address' => 255,
            'zipcode' => 50,
            'city'    => 100,
            'country' => 100,
            'phone'   => 50,
            'email'   => 255,
        ];

        $validatedData = [];

        foreach ($data as $field => $value) {
            if (!array_key_exists($field, $fieldLimits)) {
                throw new InvalidArgumentException(
                    "Champ non autorisé : {$field}."
                );
            }

            if ($value !== null && !is_string($value)) {
                throw new InvalidArgumentException(
                    "Le champ {$field} doit être une chaîne de caractères."
                );
            }

            if ($value === null) {
                if ($field === 'name') {
                    throw new InvalidArgumentException(
                        'Le nom de l’entreprise est obligatoire.'
                    );
                }

                $validatedData[$field] = null;
                continue;
            }

            $value = trim($value);

            if ($field === 'name' && $value === '') {
                throw new InvalidArgumentException(
                    'Le nom de l’entreprise est obligatoire.'
                );
            }

            // Une valeur facultative vide est enregistrée comme NULL.
            if ($value === '' && $field !== 'name') {
                $validatedData[$field] = null;
                continue;
            }

            $length = function_exists('mb_strlen')
                ? mb_strlen($value, 'UTF-8')
                : strlen($value);

            if ($length > $fieldLimits[$field]) {
                throw new InvalidArgumentException(
                    "Le champ {$field} dépasse la longueur autorisée."
                );
            }

            if ($field === 'email' && !filter_var(
                $value,
                FILTER_VALIDATE_EMAIL
            )) {
                throw new InvalidArgumentException(
                    'Adresse e-mail invalide.'
                );
            }

            $validatedData[$field] = $value;
        }

        if ($validatedData === []) {
            throw new InvalidArgumentException(
                'Aucune information à modifier.'
            );
        }

        return $validatedData;
    }
}

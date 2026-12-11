<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\HotelRepository;
use InvalidArgumentException;
use OutOfBoundsException;

/**
 * Gère les règles métier du domaine Hotels.
 */
class HotelService
{
    private HotelRepository $hotelRepository;

    /**
     * Initialise le service avec son repository.
     */
    public function __construct(HotelRepository $hotelRepository)
    {
        $this->hotelRepository = $hotelRepository;
    }

    /**
     * Récupère tous les hôtels appartenant à une entreprise.
     */
    public function getHotelsForCompany(int $companyId): array
    {
        if ($companyId <= 0) {
            throw new InvalidArgumentException(
                'Identifiant entreprise invalide.'
            );
        }

        return $this->hotelRepository->findByCompanyId($companyId);
    }

    /**
     * Récupère les informations générales d'un hôtel.
     */
    public function getHotel(int $hotelId): array
    {
        if ($hotelId <= 0) {
            throw new InvalidArgumentException(
                'Identifiant hôtel invalide.'
            );
        }

        $hotel = $this->hotelRepository->findById($hotelId);

        if ($hotel === null) {
            throw new OutOfBoundsException(
                'Hôtel introuvable.'
            );
        }

        return $hotel;
    }

    /**
     * Récupère un hôtel avec ses bâtiments, étages et chambres.
     */
    public function getHotelDetails(int $hotelId): array
    {
        if ($hotelId <= 0) {
            throw new InvalidArgumentException(
                'Identifiant hôtel invalide.'
            );
        }

        $hotel = $this->hotelRepository->findDetailsById($hotelId);

        if ($hotel === null) {
            throw new OutOfBoundsException(
                'Hôtel introuvable.'
            );
        }

        return $hotel;
    }

    /**
     * Crée un hôtel dans l'entreprise de l'utilisateur connecté.
     */
    public function createHotel(array $user, array $data): array
    {
        $companyId = (int) ($user['company_id'] ?? 0);

        if ($companyId <= 0) {
            throw new InvalidArgumentException(
                'Entreprise de l’utilisateur invalide.'
            );
        }

        $validatedData = $this->validateHotelData($data, true);

        $validatedData['company_id'] = $companyId;

        $hotelId = $this->hotelRepository->create($validatedData);

        return $this->getHotel($hotelId);
    }

    /**
     * Modifie les informations d'un hôtel.
     */
    public function updateHotel(int $hotelId, array $data): array
    {
        if ($hotelId <= 0) {
            throw new InvalidArgumentException(
                'Identifiant hôtel invalide.'
            );
        }

        $this->getHotel($hotelId);

        // L'identifiant est utilisé par l'endpoint, pas comme champ SQL.
        unset($data['id']);

        $validatedData = $this->validateHotelData($data, false);

        if (empty($validatedData)) {
            throw new InvalidArgumentException(
                'Aucune donnée à modifier.'
            );
        }

        $this->hotelRepository->updateById($hotelId, $validatedData);

        return $this->getHotel($hotelId);
    }

    /**
     * Supprime un hôtel uniquement s'il ne possède aucune dépendance directe
     * parmi les employés et les bâtiments.
     */
    public function deleteHotel(int $hotelId): void
    {
        if ($hotelId <= 0) {
            throw new InvalidArgumentException(
                'Identifiant hôtel invalide.'
            );
        }

        $this->getHotel($hotelId);

        if ($this->hotelRepository->hasWorkers($hotelId)) {
            throw new InvalidArgumentException(
                'Impossible de supprimer cet hôtel : des employés y sont rattachés.'
            );
        }

        if ($this->hotelRepository->hasBuildings($hotelId)) {
            throw new InvalidArgumentException(
                'Impossible de supprimer cet hôtel : des bâtiments y sont rattachés.'
            );
        }

        $this->hotelRepository->deleteById($hotelId);
    }

    /**
     * Vérifie et nettoie les données envoyées pour créer ou modifier un hôtel.
     */
    private function validateHotelData(array $data, bool $isCreate): array
    {
        $allowedFields = [
            'name',
            'address',
            'zipcode',
            'city',
            'country',
            'email',
            'phone',
        ];

        foreach ($data as $field => $value) {
            if (!in_array($field, $allowedFields, true)) {
                throw new InvalidArgumentException(
                    "Champ non autorisé : {$field}."
                );
            }

            if ($value !== null && !is_string($value)) {
                throw new InvalidArgumentException(
                    "Le champ {$field} doit être une chaîne de caractères."
                );
            }
        }

        $requiredFields = [
            'name',
            'address',
            'zipcode',
            'city',
            'country',
        ];

        if ($isCreate) {
            foreach ($requiredFields as $field) {
                if (
                    !array_key_exists($field, $data) ||
                    $data[$field] === null ||
                    trim($data[$field]) === ''
                ) {
                    throw new InvalidArgumentException(
                        "Le champ {$field} est obligatoire."
                    );
                }
            }
        }

        $validatedData = [];

        foreach ($data as $field => $value) {
            if ($value === null) {
                if (in_array($field, $requiredFields, true)) {
                    throw new InvalidArgumentException(
                        "Le champ {$field} ne peut pas être vide."
                    );
                }

                $validatedData[$field] = null;
                continue;
            }

            $value = trim($value);

            if (
                $value === '' &&
                in_array($field, $requiredFields, true)
            ) {
                throw new InvalidArgumentException(
                    "Le champ {$field} ne peut pas être vide."
                );
            }

            if (mb_strlen($value) > 255) {
                throw new InvalidArgumentException(
                    "Le champ {$field} ne peut pas dépasser 255 caractères."
                );
            }

            if ($field === 'email' && $value !== '') {
                if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    throw new InvalidArgumentException(
                        'Adresse email invalide.'
                    );
                }
            }

            $validatedData[$field] = $value === '' ? null : $value;
        }

        return $validatedData;
    }
}
<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\WorkerRepository;
use InvalidArgumentException;
use OutOfBoundsException;

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - WORKER SERVICE
|--------------------------------------------------------------------------
| Gère les règles métier liées aux employés.
| Les opérations sont limitées à l'entreprise authentifiée.
*/

final class WorkerService
{
    private WorkerRepository $workerRepository;

    /**
     * Initialise le service avec le repository des employés.
     */
    public function __construct(?WorkerRepository $workerRepository = null)
    {
        $this->workerRepository = $workerRepository
            ?? new WorkerRepository();
    }

    /**
     * Retourne tous les employés d'une entreprise.
     */
    public function getWorkersByCompany(int $companyId): array
    {
        $this->validateCompanyId($companyId);

        return $this->workerRepository->findAllByCompany($companyId);
    }

    /**
     * Retourne les employés d'un hôtel regroupés par rôle.
     */
    public function getWorkersByHotel(
        int $hotelId,
        int $companyId
    ): array {
        $this->validateHotelAccess($hotelId, $companyId);

        return $this->workerRepository->findAllByHotel(
            $hotelId,
            $companyId
        );
    }

    /**
     * Retourne les employés d'une entreprise organisés par hôtel.
     */
    public function getWorkersGroupedByCompany(int $companyId): array
    {
        $this->validateCompanyId($companyId);

        $result = $this->workerRepository->findAllGroupedByCompany(
            $companyId
        );

        if ($result === null) {
            throw new OutOfBoundsException(
                'Entreprise introuvable.'
            );
        }

        return $result;
    }

    /**
     * Retourne les employés de chaque hôtel de l'entreprise.
     */
    public function getWorkersGroupedByHotel(int $companyId): array
    {
        $this->validateCompanyId($companyId);

        return $this->workerRepository->findAllByCompanyGroupedByHotel(
            $companyId
        );
    }

    /**
     * Retourne les détails d'un employé.
     */
    public function getWorker(int $workerId, int $companyId): array
    {
        $this->validateWorkerId($workerId);
        $this->validateCompanyId($companyId);

        $worker = $this->workerRepository->findById(
            $workerId,
            $companyId
        );

        if ($worker === null) {
            throw new OutOfBoundsException(
                'Employé introuvable.'
            );
        }

        return $worker;
    }

    /**
     * Retourne les femmes de chambre d'un hôtel.
     */
    public function getStaffByHotel(
        int $hotelId,
        int $companyId
    ): array {
        $this->validateHotelAccess($hotelId, $companyId);

        return $this->workerRepository->findStaffByHotel(
            $hotelId,
            $companyId
        );
    }

    /**
     * Retourne les statistiques du planning par employé.
     */
    public function getPlanningStatsByHotel(
        int $hotelId,
        int $companyId,
        string $date
    ): array {
        $this->validateHotelAccess($hotelId, $companyId);

        if (!$this->isValidDate($date)) {
            throw new InvalidArgumentException(
                'Date du planning invalide.'
            );
        }

        return $this->workerRepository->findPlanningStatsByHotel(
            $hotelId,
            $companyId,
            $date
        );
    }

    /**
     * Crée un compte utilisateur et son employé associé.
     */
    public function createWorker(
        int $companyId,
        array $data
    ): array {
        $this->validateCompanyId($companyId);

        $validatedData = $this->validateWorkerData(
            $data,
            true
        );

        $validatedData['company_id'] = $companyId;
        $validatedData['password_hash'] = password_hash(
            $validatedData['password'],
            PASSWORD_DEFAULT
        );

        unset($validatedData['password']);

        $workerId = $this->workerRepository->createWithUser(
            $validatedData
        );

        return $this->getWorker($workerId, $companyId);
    }

    /**
     * Modifie les informations professionnelles d'un employé.
     */
    public function updateWorker(
        int $workerId,
        int $companyId,
        array $data
    ): array {
        $this->validateWorkerId($workerId);
        $this->validateCompanyId($companyId);

        // Vérifie l'existence et l'appartenance à l'entreprise.
        $this->getWorker($workerId, $companyId);

        $validatedData = $this->validateWorkerData(
            $data,
            false
        );

        $this->workerRepository->updateById(
            $workerId,
            $companyId,
            $validatedData
        );

        return $this->getWorker($workerId, $companyId);
    }

    /**
     * Supprime un employé et son compte utilisateur associé.
     */
    public function deleteWorker(
        int $workerId,
        int $companyId
    ): void {
        $this->validateWorkerId($workerId);
        $this->validateCompanyId($companyId);

        $this->getWorker($workerId, $companyId);

        $deleted = $this->workerRepository->deleteById(
            $workerId,
            $companyId
        );

        if (!$deleted) {
            throw new OutOfBoundsException(
                'Employé introuvable.'
            );
        }
    }

    /**
     * Vérifie les champs professionnels et les identifiants du compte.
     */
    private function validateWorkerData(
        array $data,
        bool $creating
    ): array {
        $requiredFields = [
            'lastname',
            'firstname',
            'phone',
            'email',
            'type_worker_id',
        ];

        if ($creating) {
            $requiredFields[] = 'username';
            $requiredFields[] = 'password';
        } else {
            $requiredFields[] = 'is_active';
        }

        foreach ($requiredFields as $field) {
            if (!array_key_exists($field, $data)) {
                throw new InvalidArgumentException(
                    "Champ obligatoire manquant : {$field}."
                );
            }
        }

        $validated = [];

        $stringLimits = [
            'lastname' => 255,
            'firstname' => 255,
            'phone' => 255,
            'email' => 255,
        ];

        foreach ($stringLimits as $field => $limit) {
            if (!is_string($data[$field])) {
                throw new InvalidArgumentException(
                    "Le champ {$field} doit être une chaîne de caractères."
                );
            }

            $value = trim($data[$field]);

            if ($value === '') {
                throw new InvalidArgumentException(
                    "Le champ {$field} est obligatoire."
                );
            }

            if (mb_strlen($value, 'UTF-8') > $limit) {
                throw new InvalidArgumentException(
                    "Le champ {$field} dépasse la longueur autorisée."
                );
            }

            $validated[$field] = $value;
        }

        if (!filter_var($validated['email'], FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException(
                'Adresse e-mail invalide.'
            );
        }

        $typeWorkerId = filter_var(
            $data['type_worker_id'],
            FILTER_VALIDATE_INT
        );

        if ($typeWorkerId === false || !in_array(
            $typeWorkerId,
            [1, 2, 3, 4],
            true
        )) {
            throw new InvalidArgumentException(
                'Type de personnel invalide.'
            );
        }

        $validated['type_worker_id'] = $typeWorkerId;

        $hotelId = $data['hotel_id'] ?? null;

        if ($hotelId === '' || $hotelId === 0 || $hotelId === '0') {
            $hotelId = null;
        }

        if ($hotelId !== null) {
            $hotelId = filter_var($hotelId, FILTER_VALIDATE_INT);

            if ($hotelId === false || $hotelId <= 0) {
                throw new InvalidArgumentException(
                    'Identifiant hôtel invalide.'
                );
            }
        }

        // Seul un Admin peut être créé ou affecté sans hôtel.
        if ($typeWorkerId !== 1 && $hotelId === null) {
            throw new InvalidArgumentException(
                'Un hôtel est obligatoire pour ce rôle.'
            );
        }

        $validated['hotel_id'] = $hotelId;

        if ($creating) {
            if (!is_string($data['username'])) {
                throw new InvalidArgumentException(
                    'Identifiant utilisateur invalide.'
                );
            }

            $username = trim($data['username']);

            if ($username === '' || mb_strlen($username, 'UTF-8') > 100) {
                throw new InvalidArgumentException(
                    'Identifiant utilisateur invalide.'
                );
            }

            if (!is_string($data['password']) || $data['password'] === '') {
                throw new InvalidArgumentException(
                    'Mot de passe obligatoire.'
                );
            }

            $validated['username'] = $username;
            $validated['password'] = $data['password'];
            return $validated;
        }

        $isActive = filter_var(
            $data['is_active'],
            FILTER_VALIDATE_INT
        );

        if ($isActive === false || !in_array($isActive, [0, 1], true)) {
            throw new InvalidArgumentException(
                'Disponibilité de l’employé invalide.'
            );
        }

        $validated['is_active'] = $isActive;

        return $validated;
    }

    /**
     * Vérifie que l'hôtel appartient à l'entreprise authentifiée.
     */
    private function validateHotelAccess(
        int $hotelId,
        int $companyId
    ): void {
        $this->validateCompanyId($companyId);

        if ($hotelId <= 0) {
            throw new InvalidArgumentException(
                'Identifiant hôtel invalide.'
            );
        }

        if (!$this->workerRepository->hotelBelongsToCompany(
            $hotelId,
            $companyId
        )) {
            throw new OutOfBoundsException(
                'Hôtel introuvable dans cette entreprise.'
            );
        }
    }

    /**
     * Vérifie l'identifiant d'entreprise.
     */
    private function validateCompanyId(int $companyId): void
    {
        if ($companyId <= 0) {
            throw new InvalidArgumentException(
                'Identifiant entreprise invalide.'
            );
        }
    }

    /**
     * Vérifie l'identifiant d'employé.
     */
    private function validateWorkerId(int $workerId): void
    {
        if ($workerId <= 0) {
            throw new InvalidArgumentException(
                'Identifiant employé invalide.'
            );
        }
    }

    /**
     * Vérifie le format d'une date SQL.
     */
    private function isValidDate(string $date): bool
    {
        $dateObject = \DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $date
        );

        return $dateObject !== false
            && $dateObject->format('Y-m-d') === $date;
    }
}

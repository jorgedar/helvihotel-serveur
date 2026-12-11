<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Repositories\HolidayRepository;
use DomainException;
use PDO;

class HolidayService
{
    private HolidayRepository $repository;

    private const ALLOWED_TYPES = [
        'Vacances',
        'Congé',
        'Maladie',
        'Autre',
    ];

    public function __construct(?HolidayRepository $repository = null)
    {
        if ($repository !== null) {
            $this->repository = $repository;
            return;
        }

        $this->repository = new HolidayRepository(
            Database::getConnection()
        );
    }

    public function getHolidayContext(int $holidayId): array
    {
        $holiday = $this->repository->findHoliday($holidayId);

        if ($holiday === null) {
            throw new DomainException('Absence introuvable.');
        }

        return $holiday;
    }

    public function getWorkerContext(int $workerId): array
    {
        $worker = $this->repository->findWorker($workerId);

        if ($worker === null) {
            throw new DomainException('Employé introuvable.');
        }

        if ($worker['hotel_id'] === null) {
            throw new DomainException(
                'Cet employé n’est associé à aucun hôtel.'
            );
        }

        return $worker;
    }

    public function listByHotel(int $hotelId): array
    {
        $this->validateId($hotelId, 'Hôtel');

        return $this->repository->findByHotel($hotelId);
    }

    public function listByWorker(int $workerId): array
    {
        $worker = $this->getWorkerContext($workerId);

        return [
            'worker' => [
                'worker_id' => (int) $worker['worker_id'],
                'lastname' => $worker['lastname'],
                'firstname' => $worker['firstname'],
                'type_worker_id' => (int) $worker['type_worker_id'],
                'type_worker_name' => $worker['type_worker_name'],
            ],
            'holidays' => $this->repository->findByWorker($workerId),
        ];
    }

    public function listWorkersAndHolidaysByHotel(int $hotelId): array
    {
        $this->validateId($hotelId, 'Hôtel');

        return $this->repository->findActiveHousekeepersWithHolidays(
            $hotelId
        );
    }

    public function create(array $data, int $createdBy): array
    {
        $workerId = $this->requireId($data, 'worker_id');
        $hotelId = $this->requireId($data, 'hotel_id');

        $this->validateId($createdBy, 'Créateur');

        $worker = $this->getWorkerContext($workerId);

        if ((int) $worker['hotel_id'] !== $hotelId) {
            throw new DomainException(
                'L’employé n’appartient pas à cet hôtel.'
            );
        }

        $dates = $this->validateDates(
            $data['start_date'] ?? null,
            $data['end_date'] ?? null
        );

        $type = $this->validateType($data['type'] ?? 'Vacances');

        $holidayId = $this->repository->create([
            'worker_id' => $workerId,
            'hotel_id' => $hotelId,
            'start_date' => $dates['start_date'],
            'end_date' => $dates['end_date'],
            'type' => $type,
            'created_by' => $createdBy,
        ]);

        return $this->getHolidayContext($holidayId);
    }

    public function update(array $data): array
    {
        $holidayId = $this->requireId($data, 'id');
        $workerId = $this->requireId($data, 'worker_id');
        $hotelId = $this->requireId($data, 'hotel_id');

        $this->getHolidayContext($holidayId);

        $worker = $this->getWorkerContext($workerId);

        if ((int) $worker['hotel_id'] !== $hotelId) {
            throw new DomainException(
                'L’employé n’appartient pas à cet hôtel.'
            );
        }

        $dates = $this->validateDates(
            $data['start_date'] ?? null,
            $data['end_date'] ?? null
        );

        $type = $this->validateType($data['type'] ?? null);

        $this->repository->update($holidayId, [
            'worker_id' => $workerId,
            'hotel_id' => $hotelId,
            'start_date' => $dates['start_date'],
            'end_date' => $dates['end_date'],
            'type' => $type,
        ]);

        return $this->getHolidayContext($holidayId);
    }

    public function delete(int $holidayId): void
    {
        $this->validateId($holidayId, 'Absence');

        if (!$this->repository->delete($holidayId)) {
            throw new DomainException('Absence introuvable.');
        }
    }

    private function requireId(array $data, string $field): int
    {
        if (
            !isset($data[$field])
            || filter_var($data[$field], FILTER_VALIDATE_INT) === false
            || (int) $data[$field] <= 0
        ) {
            throw new DomainException(
                'Le champ ' . $field . ' est obligatoire ou invalide.'
            );
        }

        return (int) $data[$field];
    }

    private function validateId(int $id, string $label): void
    {
        if ($id <= 0) {
            throw new DomainException($label . ' invalide.');
        }
    }

    private function validateDates(mixed $startDate, mixed $endDate): array
    {
        $startDate = $this->normalizeDate($startDate, 'Date de début');
        $endDate = $this->normalizeDate($endDate, 'Date de fin');

        if ($startDate > $endDate) {
            throw new DomainException(
                'La date de début doit être antérieure ou égale à la date de fin.'
            );
        }

        return [
            'start_date' => $startDate,
            'end_date' => $endDate,
        ];
    }

    private function normalizeDate(mixed $value, string $label): string
    {
        if (!is_string($value)) {
            throw new DomainException($label . ' invalide.');
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = \DateTimeImmutable::getLastErrors();

        if (
            $date === false
            || ($errors !== false && (
                $errors['warning_count'] > 0
                || $errors['error_count'] > 0
            ))
            || $date->format('Y-m-d') !== $value
        ) {
            throw new DomainException(
                $label . ' invalide. Format attendu : YYYY-MM-DD.'
            );
        }

        return $date->format('Y-m-d');
    }

    private function validateType(mixed $type): string
    {
        if (!is_string($type) || !in_array($type, self::ALLOWED_TYPES, true)) {
            throw new DomainException(
                'Type d’absence invalide.'
            );
        }

        return $type;
    }
}
<?php
/**
 * Règles métier de consultation des historiques d'incidents.
 */
namespace App\Services;

use App\Repositories\LogStateIncidentRepository;
use DomainException;
use DateTimeImmutable;

class LogStateIncidentService
{
    public function __construct(
        private LogStateIncidentRepository $repository
    ) {
    }

    public function listLogstateIncidentHotelDate(array $data): array
    {
        $hotelId = $this->validateId($data['hotel_id'] ?? null);
        $date = $this->validateDate($data['date'] ?? null);

        return $this->repository->findByHotelAndDate($hotelId, $date);
    }

    public function listLogstateIncidentRoomDate(array $data): array
    {
        $roomId = $this->validateId($data['room_id'] ?? null);
        $date = $this->validateDate($data['date'] ?? null);

        return $this->repository->findByRoomAndDate($roomId, $date);
    }

    public function incidentLogHistory(int $incidentId): array
    {
        $this->validateId($incidentId);

        $incident = $this->repository->findIncidentDetails($incidentId);

        if ($incident === null) {
            throw new DomainException("Incident introuvable.");
        }

        $history = $this->repository->findHistoryByIncident($incidentId);

        return [
            'incident' => $incident,
            'history' => $history,
        ];
    }

    private function validateId(mixed $value): int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT);

        if ($id === false || $id <= 0) {
            throw new DomainException("Identifiant invalide.");
        }

        return $id;
    }

    private function validateDate(mixed $value): string
    {
        if (!is_string($value)) {
            throw new DomainException("La date est obligatoire.");
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = DateTimeImmutable::getLastErrors();

        if (
            $date === false
            || (
                $errors !== false
                && (
                    $errors['warning_count'] > 0
                    || $errors['error_count'] > 0
                )
            )
            || $date->format('Y-m-d') !== $value
        ) {
            throw new DomainException(
                "La date doit être au format YYYY-MM-DD."
            );
        }

        return $value;
    }

}
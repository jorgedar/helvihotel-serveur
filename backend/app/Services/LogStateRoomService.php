<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\LogStateRoomRepository;
use InvalidArgumentException;
use RuntimeException;

final class LogStateRoomService
{
    private LogStateRoomRepository $repository;

    public function __construct()
    {
        $this->repository = new LogStateRoomRepository();
    }

    public function getHotelIdByRoom(int $roomId): int
    {
        $this->validatePositiveId($roomId, 'room_id');

        $hotelId = $this->repository->findHotelIdByRoom($roomId);

        if ($hotelId === null) {
            throw new RuntimeException('Chambre introuvable.');
        }

        return $hotelId;
    }

    public function getRoomHistory(int $roomId, string $date): array
    {
        $this->validatePositiveId($roomId, 'room_id');
        $this->validateDate($date);

        $room = $this->repository->findRoom($roomId);

        if ($room === null) {
            throw new RuntimeException('Chambre introuvable.');
        }

        $history = $this->repository->findRoomHistory($roomId, $date);

        return [
            'room' => $room,
            'history' => $history
        ];
    }

    public function getHotelHistory(int $hotelId, string $date): array
    {
        $this->validatePositiveId($hotelId, 'hotel_id');
        $this->validateDate($date);

        return [
            'logs' => $this->repository->findHotelHistory($hotelId, $date)
        ];
    }

    private function validatePositiveId(int $id, string $field): void
    {
        if ($id <= 0) {
            throw new InvalidArgumentException(
                "Le champ {$field} doit être un identifiant valide."
            );
        }
    }

    private function validateDate(string $date): void
    {
        $parsedDate = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        if (
            $parsedDate === false
            || $parsedDate->format('Y-m-d') !== $date
        ) {
            throw new InvalidArgumentException(
                'La date doit respecter le format YYYY-MM-DD.'
            );
        }
    }
}
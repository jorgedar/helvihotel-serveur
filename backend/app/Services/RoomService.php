<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\RoomRepository;
use InvalidArgumentException;
use OutOfBoundsException;
use Throwable;

final class RoomService
{
    private RoomRepository $roomRepository;

    public function __construct(?RoomRepository $roomRepository = null)
    {
        $this->roomRepository = $roomRepository ?? new RoomRepository();
    }

    private function validateId(int $id, string $fieldName): void
    {
        if ($id <= 0) {
            throw new InvalidArgumentException(
                "Le paramètre {$fieldName} doit être un identifiant valide."
            );
        }
    }

    private function normalizeBusinessFlag(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value)) {
            return (int) $value === 1;
        }

        $normalized = strtolower(trim((string) $value));

        return in_array($normalized, ['1', 'true', 'yes'], true);
    }

    private function normalizeOccupancyStatus(mixed $value): ?string
    {
        $normalized = strtolower(trim((string) $value));

        return $normalized === '' ? null : $normalized;
    }

    private function occupancyStatusMeansOccupied(mixed $value): bool
    {
        $value = $this->normalizeOccupancyStatus($value);

        if ($value === null) {
            return false;
        }

        return in_array(
            $value,
            [
                'occupied',
                'stayover',
                'checkout',
                'in house',
                'inhouse',
                'resident',
            ],
            true
        );
    }

    private function getCleaningContextCode(array $source): string
    {
        $hasCheckoutToday = $this->normalizeBusinessFlag(
            $source['has_checkout_today'] ?? null
        );

        $hasArrivalToday = $this->normalizeBusinessFlag(
            $source['has_arrival_today'] ?? null
        );

        $isStayover = $this->normalizeBusinessFlag(
            $source['is_stayover'] ?? null
        );

        $occupancyStatus = $this->normalizeOccupancyStatus(
            $source['occupancy_status'] ?? null
        );

        if ($hasCheckoutToday) {
            return 'checkout';
        }

        if ($hasArrivalToday) {
            return 'arrival';
        }

        if ($isStayover || $occupancyStatus === 'stayover') {
            return 'stayover';
        }

        if ($occupancyStatus === 'occupied') {
            return 'occupied';
        }

        return 'free';
    }

    private function getCleaningContextPriority(string $code): string
    {
        return match ($code) {
            'checkout', 'arrival' => 'high',
            'stayover', 'occupied' => 'medium',
            default => 'low',
        };
    }

    private function parseContextDate(mixed $value): ?\DateTime
    {
        if ($value === null) {
            return null;
        }

        $normalized = trim((string) $value);

        if ($normalized === '') {
            return null;
        }

        try {
            return new \DateTime(substr($normalized, 0, 10));
        } catch (\Exception) {
            return null;
        }
    }

    private function getCleaningContextDurationDays(
        array $source,
        ?string $effectiveDate = null
    ): ?int {
        $contextCode = $this->getCleaningContextCode($source);

        if ($contextCode === 'arrival') {
            return 0;
        }

        $startDate = $this->parseContextDate(
            $source['active_reservation_start_date'] ?? null
        );

        $endDate = $this->parseContextDate(
            $source['active_reservation_end_date'] ?? null
        );

        if ($startDate && $endDate) {
            $days = (int) $startDate->diff($endDate)->format('%r%a');

            return $days > 0 ? $days : null;
        }

        if ($startDate && $effectiveDate !== null) {
            $referenceDate = $this->parseContextDate($effectiveDate);

            if ($referenceDate) {
                $days = (int) $startDate
                    ->diff($referenceDate)
                    ->format('%r%a');

                return $days >= 0 ? $days : null;
            }
        }

        return null;
    }

    private function buildCleaningContextData(
        array $source,
        ?string $effectiveDate = null
    ): array {
        $code = $this->getCleaningContextCode($source);

        return [
            'cleaning_context_code' => $code,
            'cleaning_context_priority' => $this->getCleaningContextPriority($code),
            'cleaning_context_needs_cleaning' => $code === 'free' ? 0 : 1,
            'cleaning_context_duration_days' => $this->getCleaningContextDurationDays(
                $source,
                $effectiveDate
            ),
        ];
    }

    private function decorateRoomOccupancyData(
        array &$room,
        ?string $effectiveDate = null
    ): void {
        $occupancyStatus = $room['occupancy_status'] ?? null;

        if ($occupancyStatus === null || trim((string) $occupancyStatus) === '') {
            $room['is_occupied'] = null;
            $room['occupancy_badge_label'] = null;
        } else {
            $isOccupied = $this->occupancyStatusMeansOccupied($occupancyStatus);

            $room['is_occupied'] = $isOccupied;
            $room['occupancy_badge_label'] = $isOccupied
                ? 'Occupée'
                : 'Libre';
        }

        $room += $this->buildCleaningContextData(
            $room,
            $effectiveDate
        );
    }

    private function decorateRooms(array $rooms): array
    {
        $effectiveDate = date('Y-m-d');

        foreach ($rooms as &$room) {
            $this->decorateRoomOccupancyData($room, $effectiveDate);
        }

        unset($room);

        return $rooms;
    }

    private function buildGroupedRooms(array $rows): array
    {
        $result = [];

        foreach ($rows as $row) {
            $buildingId = $row['building_id'];
            $floorId = $row['floor_id'];
            $roomId = $row['room_id'];

            if (!isset($result[$buildingId])) {
                $result[$buildingId] = [
                    'building_id' => $buildingId,
                    'building_name' => $row['building_name'],
                    'floors' => [],
                ];
            }

            if (!isset($result[$buildingId]['floors'][$floorId])) {
                $result[$buildingId]['floors'][$floorId] = [
                    'floor_id' => $floorId,
                    'floor' => $row['floor'],
                    'rooms' => [],
                ];
            }

            if (!isset(
                $result[$buildingId]['floors'][$floorId]['rooms'][$roomId]
            )) {
                $room = [
                    'room_id' => $roomId,
                    'room' => $row['room'],
                    'capacity' => $row['capacity'],
                    'description' => $row['description'],
                    'type_room_name' => $row['type_room_name'],
                    'state_room_id' => $row['state_room_id'],
                    'state_room_name' => $row['state_room_name'],
                    'building_id' => $buildingId,
                    'building_name' => $row['building_name'],
                    'has_checkout_today' => (int) ($row['has_checkout_today'] ?? 0),
                    'has_arrival_today' => (int) ($row['has_arrival_today'] ?? 0),
                    'has_arrival_tomorrow' => (int) ($row['has_arrival_tomorrow'] ?? 0),
                    'is_stayover' => (int) ($row['is_stayover'] ?? 0),
                    'occupancy_status' => $row['occupancy_status'],
                    'active_reservation_start_date' =>
                        $row['active_reservation_start_date'],
                    'active_reservation_end_date' =>
                        $row['active_reservation_end_date'],
                    'current_reservation_external_id' =>
                        $row['current_reservation_external_id'],
                    'next_arrival_date' => $row['next_arrival_date'],
                    'incidents' => [],
                ];

                $this->decorateRoomOccupancyData($room, date('Y-m-d'));

                $result[$buildingId]['floors'][$floorId]['rooms'][$roomId] = $room;
            }

            if (!empty($row['incident_id'])) {
                $result[$buildingId]['floors'][$floorId]['rooms'][$roomId]
                    ['incidents'][] = [
                        'incident_id' => $row['incident_id'],
                        'title' => $row['incident_title'],
                        'state_incident_id' => $row['state_incident_id'],
                    ];
            }
        }

        $groupedData = array_values(array_map(
            static function (array $building): array {
                $building['floors'] = array_values(array_map(
                    static function (array $floor): array {
                        $floor['rooms'] = array_values($floor['rooms']);

                        return $floor;
                    },
                    $building['floors']
                ));

                return $building;
            },
            $result
        ));

        return $groupedData;
    }

    public function getByHotel(int $hotelId): array
    {
        $this->validateId($hotelId, 'hotel_id');

        return $this->decorateRooms(
            $this->roomRepository->findByHotel($hotelId)
        );
    }

    public function getByHotelGroupedByBuilding(int $hotelId): array
    {
        $this->validateId($hotelId, 'hotel_id');

        $rows = $this->roomRepository->findByHotelGroupedByBuilding($hotelId);

        return $this->buildGroupedRooms($rows);
    }

    public function getByBuilding(int $buildingId): array
    {
        $this->validateId($buildingId, 'building_id');

        return $this->decorateRooms(
            $this->roomRepository->findByBuilding($buildingId)
        );
    }

    public function getByFloor(int $floorId): array
    {
        $this->validateId($floorId, 'floor_id');

        return $this->decorateRooms(
            $this->roomRepository->findByFloor($floorId)
        );
    }

    public function getDetails(int $roomId): array
    {
        $this->validateId($roomId, 'room_id');

        $data = $this->roomRepository->findDetails($roomId);

        if ($data === null) {
            throw new OutOfBoundsException('Chambre introuvable.');
        }

        $room = $data['room'];
        $contextCode = $this->getCleaningContextCode($room);

        $roomDetails = [
            'id' => $room['id'],
            'room' => $room['room'],
            'capacity' => $room['capacity'],
            'description' => $room['description'],
            'floor' => $room['floor'],
            'floor_id' => $room['floor_id'],
            'hotel' => [
                'id' => $room['hotel_id'],
                'name' => $room['hotel_name'],
            ],
            'building' => [
                'building_name' => $room['building_name'],
                'building_id' => $room['building_id'],
            ],
            'state_room' => [
                'id' => $room['state_room_id'],
                'name' => $room['state_room_name'],
            ],
            'has_checkout_today' => (int) ($room['has_checkout_today'] ?? 0),
            'has_arrival_today' => (int) ($room['has_arrival_today'] ?? 0),
            'has_arrival_tomorrow' => (int) ($room['has_arrival_tomorrow'] ?? 0),
            'is_stayover' => (int) ($room['is_stayover'] ?? 0),
            'occupancy_status' => $room['occupancy_status'],
            'is_occupied' => ($room['occupancy_status'] ?? null) === null
                ? null
                : $this->occupancyStatusMeansOccupied($room['occupancy_status']),
            'occupancy_badge_label' => ($room['occupancy_status'] ?? null) === null
                ? null
                : (
                    $this->occupancyStatusMeansOccupied($room['occupancy_status'])
                        ? 'Occupée'
                        : 'Libre'
                ),
            'cleaning_context_code' => $contextCode,
            'cleaning_context_priority' =>
                $this->getCleaningContextPriority($contextCode),
            'cleaning_context_needs_cleaning' =>
                $contextCode === 'free' ? 0 : 1,
            'cleaning_context_duration_days' =>
                $this->getCleaningContextDurationDays($room, date('Y-m-d')),
            'active_reservation_start_date' =>
                $room['active_reservation_start_date'],
            'active_reservation_end_date' =>
                $room['active_reservation_end_date'],
            'current_reservation_external_id' =>
                $room['current_reservation_external_id'],
            'next_arrival_date' => $room['next_arrival_date'],
            'type_room' => [
                'id' => $room['type_room_id'],
                'name' => $room['type_room_name'],
            ],
            'options' => $data['options'],
            'incidents' => $data['incidents'],
            'comments' => $data['comments'],
        ];

        return $roomDetails;
    }

    public function getHotelIdByRoomId(int $roomId): ?int
    {
        if ($roomId <= 0) {
            throw new InvalidArgumentException('Identifiant de chambre invalide.');
        }

        return $this->roomRepository->findHotelIdByRoomId($roomId);
    }

    private function validateRoomData(array $data, bool $isUpdate = false): array
    {
        $requiredFields = [
            'room',
            'capacity',
            'floor_id',
            'hotel_id',
            'building_id',
            'state_room_id',
        ];

        foreach ($requiredFields as $field) {
            if (!array_key_exists($field, $data) || $data[$field] === '') {
                throw new InvalidArgumentException(
                    "Le champ {$field} est obligatoire."
                );
            }
        }

        $typeRoomId = $data['type_room_id']
            ?? $data['typeroom_id']
            ?? null;

        if ($typeRoomId === null || $typeRoomId === '') {
            throw new InvalidArgumentException(
                'Le champ type_room_id est obligatoire.'
            );
        }

        if (!is_numeric($data['capacity']) || (int) $data['capacity'] <= 0) {
            throw new InvalidArgumentException(
                'La capacité doit être un nombre entier supérieur à zéro.'
            );
        }

        foreach (
            ['floor_id', 'hotel_id', 'building_id', 'state_room_id']
            as $field
        ) {
            if (!is_numeric($data[$field]) || (int) $data[$field] <= 0) {
                throw new InvalidArgumentException(
                    "Le champ {$field} doit être un identifiant valide."
                );
            }
        }

        if (!is_numeric($typeRoomId) || (int) $typeRoomId <= 0) {
            throw new InvalidArgumentException(
                'Le champ type_room_id doit être un identifiant valide.'
            );
        }

        $data['capacity'] = (int) $data['capacity'];
        $data['floor_id'] = (int) $data['floor_id'];
        $data['hotel_id'] = (int) $data['hotel_id'];
        $data['building_id'] = (int) $data['building_id'];
        $data['state_room_id'] = (int) $data['state_room_id'];
        $data['type_room_id'] = (int) $typeRoomId;

        if (!is_string($data['room']) || trim($data['room']) === '') {
            throw new InvalidArgumentException(
                'Le nom ou numéro de chambre est obligatoire.'
            );
        }

        $data['room'] = trim($data['room']);

        return $data;
    }

    public function create(array $data): int
    {
        $data = $this->validateRoomData($data);

        return $this->roomRepository->create($data);
    }

    public function update(int $roomId, array $data): void
    {
        $this->validateId($roomId, 'room_id');

        $data = $this->validateRoomData($data, true);

        if (!$this->roomRepository->update($roomId, $data)) {
            throw new \RuntimeException(
                'La modification de la chambre a échoué.'
            );
        }
    }

    public function delete(int $roomId): void
    {
        $this->validateId($roomId, 'room_id');

        if (!$this->roomRepository->delete($roomId)) {
            throw new OutOfBoundsException('Aucune chambre trouvée.');
        }
    }

    public function updateStateRoom(array $data): void
    {
        foreach (['room_id', 'new_state_id', 'worker_id'] as $field) {
            if (
                !isset($data[$field])
                || !is_numeric($data[$field])
                || (int) $data[$field] <= 0
            ) {
                throw new InvalidArgumentException(
                    "Le champ {$field} doit être un identifiant valide."
                );
            }

            $data[$field] = (int) $data[$field];
        }

        $roomId = $data['room_id'];
        $newStateId = $data['new_state_id'];
        $workerId = $data['worker_id'];

        $this->roomRepository->beginTransaction();

        try {
            $oldStateId = $this->roomRepository->findStateId($roomId);

            if ($oldStateId === null) {
                throw new OutOfBoundsException('Chambre introuvable.');
            }

            $this->roomRepository->updateStateRoom($roomId, $newStateId);

            $this->roomRepository->createStateLog(
                $oldStateId,
                $newStateId,
                $roomId,
                $workerId
            );

            $this->roomRepository->commit();
        } catch (Throwable $e) {
            $this->roomRepository->rollBack();

            throw $e;
        }
    }
}
<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Repositories\NotificationRepository;
use DomainException;
use PDO;

final class NotificationService
{
    private PDO $pdo;
    private NotificationRepository $repository;

    public function __construct(
        ?NotificationRepository $repository = null
    ) {
        $this->pdo = Database::getConnection();

        $this->repository = $repository
            ?? new NotificationRepository($this->pdo);
    }

    public function listForUser(
        int $userId,
        int $hotelId,
        int $limit = 20,
        ?string $cursor = null
    ): array {
        $this->validateScope($userId, $hotelId);

        $safeLimit = max(1, min(50, $limit));

        return $this->repository->listForUser(
            $userId,
            $hotelId,
            $safeLimit,
            $this->parseCursor($cursor)
        );
    }

    public function countUnread(int $userId, int $hotelId): int
    {
        $this->validateScope($userId, $hotelId);

        return $this->repository->countUnread(
            $userId,
            $hotelId
        );
    }

    public function markOneAsRead(
        int $notificationId,
        int $userId,
        int $hotelId
    ): void {
        if ($notificationId <= 0) {
            throw new DomainException('Identifiant de notification invalide.');
        }

        $this->validateScope($userId, $hotelId);

        $this->repository->markOneAsRead(
            $notificationId,
            $userId,
            $hotelId
        );
    }

    public function markAllAsRead(int $userId, int $hotelId): void
    {
        $this->validateScope($userId, $hotelId);

        $this->repository->markAllAsRead(
            $userId,
            $hotelId
        );
    }

    /**
     * Notification lors de l'affectation d'une chambre.
     */
    public function createRoomAssignmentNotification(array $data): array
    {
        $workerId = (int) ($data['worker_id'] ?? 0);
        $roomId = (int) ($data['room_id'] ?? 0);
        $hotelId = (int) ($data['hotel_id'] ?? 0);

        if ($workerId <= 0 || $roomId <= 0 || $hotelId <= 0) {
            throw new DomainException(
                'Informations insuffisantes pour notifier l’affectation de la chambre.'
            );
        }

        $worker = $this->requireWorkerWithUser($workerId);

        $roomLabel = isset($data['room_label']) && $data['room_label'] !== ''
            ? (string) $data['room_label']
            : ($this->repository->findRoomLabel($roomId) ?? (string) $roomId);

        $payload = [
            'target' => 'room',
            'room_id' => $roomId,
            'room_label' => $roomLabel,
        ];

        if (!empty($data['planning_id'])) {
            $payload['planning_id'] = (int) $data['planning_id'];
        }

        return $this->repository->create([
            'user_id' => (int) $worker['user_id'],
            'hotel_id' => $hotelId,
            'type' => 'room_assignment',
            'title' => 'Nouvelle chambre assignée',
            'message' => 'Chambre ' . $roomLabel . ' vous a été assignée',
            'idempotency_key' => $this->buildIdempotencyKey(
                'room_assignment',
                $roomId,
                $workerId
            ),
            'payload' => $payload,
        ]);
    }

    /**
     * Notification lors de l'affectation d'un incident.
     */
    public function createIncidentAssignmentNotification(array $data): array
    {
        $incidentId = (int) ($data['incident_id'] ?? 0);
        $workerId = (int) ($data['worker_id'] ?? 0);

        if ($incidentId <= 0 || $workerId <= 0) {
            throw new DomainException(
                'Informations insuffisantes pour notifier l’affectation de l’incident.'
            );
        }

        $incident = $this->repository->findIncidentContext($incidentId);

        if ($incident === null) {
            throw new DomainException('Incident introuvable.');
        }

        $worker = $this->requireWorkerWithUser($workerId);

        $title = trim((string) ($incident['title'] ?? ''));

        $message = $title !== ''
            ? 'L’incident "' . $title . '" vous a été assigné'
            : 'Un incident vous a été assigné';

        return $this->repository->create([
            'user_id' => (int) $worker['user_id'],
            'hotel_id' => (int) $incident['hotel_id'],
            'type' => 'incident_assignment',
            'title' => 'Incident assigné',
            'message' => $message,
            'idempotency_key' => $this->buildIdempotencyKey(
                'incident_assignment',
                $incidentId,
                $workerId
            ),
            'payload' => [
                'target' => 'incident',
                'incident_id' => $incidentId,
                'room_id' => (int) $incident['room_id'],
            ],
        ]);
    }

    /**
     * Notification des Gouvernantes lors de la création d'un incident.
     */
    public function createNewIncidentNotificationForManagers(
        array $data
    ): array {
        $incidentId = (int) ($data['incident_id'] ?? 0);

        if ($incidentId <= 0) {
            throw new DomainException('Identifiant d’incident invalide.');
        }

        $incident = $this->repository->findIncidentContext($incidentId);

        if ($incident === null) {
            throw new DomainException('Incident introuvable.');
        }

        $creatorWorkerId = (int) ($data['creator_worker_id'] ?? 0);

        if ($creatorWorkerId <= 0) {
            throw new DomainException(
                'Identifiant du créateur de l’incident invalide.'
            );
        }

        $creator = $this->repository->findWorkerContext($creatorWorkerId);

        if ($creator === null) {
            throw new DomainException(
                'Créateur de l’incident introuvable.'
            );
        }

        // V1 : cette notification concerne les incidents signalés
        // par une Femme de chambre.
        if ((int) $creator['type_worker_id'] !== 3) {
            return [
                'status' => true,
                'skipped' => true,
            ];
        }

        // Vérifier également que le créateur dépend du même hôtel.
        if (
            (int) $creator['hotel_id'] !== (int) $incident['hotel_id']
        ) {
            throw new DomainException(
                'Le créateur ne dépend pas de l’hôtel de cet incident.'
            );
        }

        $excludeWorkerId = isset($data['exclude_worker_id'])
            ? (int) $data['exclude_worker_id']
            : null;

        $managerIds = $this->repository
            ->listActiveWorkersByHotelAndRole(
                (int) $incident['hotel_id'],
                2,
                $excludeWorkerId
            );

        if ($managerIds === []) {
            return [
                'status' => true,
                'skipped' => true,
            ];
        }

        $title = trim((string) ($incident['title'] ?? ''));
        $roomLabel = trim((string) ($incident['room_label'] ?? ''));

        $message = $title !== ''
            ? 'Nouvel incident signalé : "' . $title . '" - chambre ' . $roomLabel
            : 'Un nouvel incident a été signalé en chambre ' . $roomLabel;

        foreach ($managerIds as $managerId) {
            $manager = $this->repository->findWorkerContext($managerId);

            if (
                $manager === null
                || empty($manager['user_id'])
            ) {
                continue;
            }

            $this->repository->create([
                'user_id' => (int) $manager['user_id'],
                'hotel_id' => (int) $incident['hotel_id'],
                'type' => 'new_incident',
                'title' => 'Nouvel incident',
                'message' => $message,
                'idempotency_key' => $this->buildIdempotencyKey(
                    'new_incident',
                    $incidentId,
                    $managerId
                ),
                'payload' => [
                    'target' => 'incident',
                    'incident_id' => $incidentId,
                    'room_id' => (int) $incident['room_id'],
                ],
            ]);
        }

        return [
            'status' => true,
            'skipped' => false,
        ];
    }

    private function validateScope(int $userId, int $hotelId): void
    {
        if ($userId <= 0 || $hotelId <= 0) {
            throw new DomainException(
                'Utilisateur ou hôtel invalide.'
            );
        }
    }

    private function requireWorkerWithUser(int $workerId): array
    {
        $worker = $this->repository->findWorkerContext($workerId);

        if ($worker === null || empty($worker['user_id'])) {
            throw new DomainException(
                'Employé introuvable ou sans compte utilisateur.'
            );
        }

        return $worker;
    }

    private function buildIdempotencyKey(
        string $type,
        int $entityId,
        int $workerId
    ): string {
        return $type . ':'
            . $entityId . ':'
            . $workerId . ':'
            . date('YmdHi');
    }

    private function parseCursor(?string $cursor): ?array
    {
        if ($cursor === null || $cursor === '') {
            return null;
        }

        $decoded = base64_decode($cursor, true);

        if ($decoded === false) {
            return null;
        }

        $data = json_decode($decoded, true);

        if (
            !is_array($data)
            || empty($data['created_at'])
            || empty($data['id'])
            || !is_numeric($data['id'])
        ) {
            return null;
        }

        return [
            'created_at' => (string) $data['created_at'],
            'id' => (int) $data['id'],
        ];
    }
}
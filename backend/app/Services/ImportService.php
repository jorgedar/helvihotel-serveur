<?php

/**
 * Centralise la logique métier des imports de profils, réservations et états métier des chambres.
 */

namespace App\Services;

use App\Repositories\ImportRepository;
use DateTimeImmutable;
use PDO;
use RuntimeException;
use Throwable;

class ImportService
{
    private ImportRepository $repository;

    public function __construct(?ImportRepository $repository = null)
    {
        $this->repository = $repository ?? new ImportRepository();
    }

    /* =========================================================
     * PROFILS D'IMPORT
     * ======================================================= */

    public function listHotelImportProfiles(int $hotelId): array
    {
        $this->assertHotelId($hotelId);

        return $this->repository->listHotelImportProfiles($hotelId);
    }

    public function saveHotelImportProfile(array $input, int $hotelId): int
    {
        $this->assertHotelId($hotelId);

        $name = trim((string) ($input['name'] ?? ''));
        $fileType = trim((string) ($input['file_type'] ?? ''));

        if ($name === '' || $fileType === '') {
            throw new RuntimeException('Le nom et le type de fichier sont obligatoires.');
        }

        $fileType = strtolower($fileType);

        if (!in_array($fileType, ['csv', 'excel', 'xlsx', 'xls', 'json'], true)) {
            throw new RuntimeException('Le type de fichier indiqué n’est pas pris en charge.');
        }

        $config = $this->normalizeConfigObject($input['config'] ?? $input['config_json'] ?? []);

        $profile = [
            'id' => isset($input['id']) ? (int) $input['id'] : null,
            'hotel_id' => $hotelId,
            'name' => $name,
            'file_type' => $fileType,
            'delimiter' => (string) ($input['delimiter'] ?? ','),
            'date_format' => (string) ($input['date_format'] ?? 'Y-m-d'),
            'config_json' => json_encode(
                $config,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            ),
        ];

        if ($profile['delimiter'] === '') {
            $profile['delimiter'] = ',';
        }

        if ($profile['date_format'] === '') {
            $profile['date_format'] = 'Y-m-d';
        }

        return $this->repository->saveHotelImportProfile($profile, $hotelId);
    }

    /* =========================================================
     * IMPORT DES RÉSERVATIONS
     * ======================================================= */

    public function previewRoomReservationImport(
        int $hotelId,
        array $input
    ): array {
        $this->assertHotelId($hotelId);

        $prepared = $this->prepareReservationImport($hotelId, $input);

        return $this->buildReservationPreviewResponse($prepared);
    }

    public function applyRoomReservationImport(
        int $hotelId,
        array $input
    ): array {
        $this->assertHotelId($hotelId);

        $prepared = $this->prepareReservationImport($hotelId, $input);

        $validRows = array_values(array_filter(
            $prepared['rows'],
            static fn (array $row): bool => empty($row['errors'])
        ));

        if ($validRows === []) {
            throw new RuntimeException(
                'Aucune réservation valide à importer. Consultez la prévisualisation pour identifier les erreurs.'
            );
        }

        if (!$this->repository->reservationImportsTableExists()) {
            throw new RuntimeException(
                'La table room_reservation_imports est introuvable.'
            );
        }

        $db = $this->repository->getConnection();

        try {
            $db->beginTransaction();

            $imported = 0;

            foreach ($validRows as $row) {
                $this->repository->upsertReservationImportRow(
                    $hotelId,
                    [
                        'room_id' => $row['room_id'],
                        'room_number_raw' => $row['room_number_raw'],
                        'reservation_external_id' => $row['reservation_external_id'],
                        'start_date' => $row['start_date'],
                        'end_date' => $row['end_date'],
                        'profile_id' => $prepared['profile_id'],
                    ]
                );

                $imported++;
            }

            /*
             * L'import est additif : les réservations absentes du fichier
             * ne sont pas supprimées du snapshot existant.
             */
            $snapshot = $this->repository->loadHotelReservationSnapshot($hotelId);
            $derivedRows = $this->deriveBusinessStatusFromReservations($snapshot);

            foreach ($derivedRows as $derivedRow) {
                $this->repository->upsertRoomBusinessStatus($hotelId, $derivedRow);

                $this->syncRoomStateFromBusinessStatus(
                    $hotelId,
                    $derivedRow,
                    $prepared['states_index'],
                    $prepared['rooms_touched_today']
                );
            }

            $db->commit();

            return [
                'imported' => $imported,
                'total' => count($prepared['rows']),
                'invalid' => count($prepared['rows']) - count($validRows),
                'business_status_updated' => count($derivedRows),
            ];
        } catch (Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }

            throw $exception;
        }
    }

    private function prepareReservationImport(
        int $hotelId,
        array $input
    ): array {
        $profile = $this->findProfileFromInput($hotelId, $input);
        $config = $this->mergeConfig(
            $this->defaultReservationImportConfig(),
            $profile['config'] ?? [],
            $input['config'] ?? []
        );

        $rows = $this->normalizeImportRows($input['rows'] ?? $input['data'] ?? []);

        if ($rows === []) {
            throw new RuntimeException('Le fichier ne contient aucune ligne à importer.');
        }

        $rooms = $this->repository->getHotelRooms($hotelId);
        $roomIndex = $this->buildHotelRoomIndex($rooms);

        $existingReservations = $this->repository->loadHotelReservationSnapshot($hotelId);
        $existingIndexes = $this->buildExistingReservationIndexes($existingReservations);

        $preparedRows = [];

        foreach ($rows as $index => $sourceRow) {
            $lineNumber = $index + 1;

            $roomValue = $this->getMappedRowValue(
                $sourceRow,
                $config['room_column'] ?? null,
                ['room', 'room_number', 'roomnumber', 'chambre', 'numero_chambre', 'num_chambre']
            );

            $startValue = $this->getMappedRowValue(
                $sourceRow,
                $config['start_date_column'] ?? null,
                ['start_date', 'arrival_date', 'arrival', 'checkin', 'date_arrivee', 'date_debut']
            );

            $endValue = $this->getMappedRowValue(
                $sourceRow,
                $config['end_date_column'] ?? null,
                ['end_date', 'departure_date', 'departure', 'checkout', 'date_depart', 'date_fin']
            );

            $externalId = $this->getMappedRowValue(
                $sourceRow,
                $config['reservation_id_column'] ?? null,
                ['reservation_id', 'external_id', 'booking_id', 'id_reservation', 'reference']
            );

            $roomMatch = $this->resolveRoomImportRow($roomValue, $roomIndex);
            $startDate = $this->normalizeImportDateValue(
                $startValue,
                (string) ($profile['date_format'] ?? $config['date_format'] ?? 'Y-m-d')
            );
            $endDate = $this->normalizeImportDateValue(
                $endValue,
                (string) ($profile['date_format'] ?? $config['date_format'] ?? 'Y-m-d')
            );

            $row = [
                'line' => $lineNumber,
                'room_number_raw' => trim((string) ($roomValue ?? '')),
                'room_id' => $roomMatch['room_id'] ?? null,
                'reservation_external_id' => $this->normalizeReservationExternalId($externalId),
                'start_date' => $startDate,
                'end_date' => $endDate,
                'errors' => [],
                'warnings' => [],
                'source' => $sourceRow,
            ];

            if ($row['room_number_raw'] === '') {
                $row['errors'][] = 'Numéro de chambre manquant.';
            } elseif (($roomMatch['status'] ?? '') === 'not_found') {
                $row['errors'][] = 'Chambre introuvable dans cet hôtel.';
            } elseif (($roomMatch['status'] ?? '') === 'ambiguous') {
                $row['errors'][] = 'Plusieurs chambres correspondent à cette valeur.';
            }

            if ($startDate === null) {
                $row['errors'][] = 'Date d’arrivée invalide ou manquante.';
            }

            if ($endDate === null) {
                $row['errors'][] = 'Date de départ invalide ou manquante.';
            }

            if ($startDate !== null && $endDate !== null && $endDate <= $startDate) {
                $row['errors'][] = 'La date de départ doit être postérieure à la date d’arrivée.';
            }

            $preparedRows[] = $row;
        }

        $this->markDuplicateReservationExternalIds($preparedRows);
        $this->validateReservationImportRows($preparedRows, $existingIndexes);
        $this->detectImportedReservationOverlaps($preparedRows);

        return [
            'hotel_id' => $hotelId,
            'profile_id' => $profile['id'] ?? null,
            'rows' => $preparedRows,
            'states_index' => $this->buildRoomStatesIndex(
                $this->repository->getRoomStates()
            ),
            'rooms_touched_today' => $this->repository->getRoomsTouchedToday($hotelId),
        ];
    }

    private function buildReservationPreviewResponse(array $prepared): array
    {
        $valid = 0;
        $invalid = 0;

        foreach ($prepared['rows'] as $row) {
            if (empty($row['errors'])) {
                $valid++;
            } else {
                $invalid++;
            }
        }

        return [
            'total' => count($prepared['rows']),
            'valid' => $valid,
            'invalid' => $invalid,
            'rows' => $prepared['rows'],
        ];
    }

    private function validateReservationImportRows(
        array &$rows,
        array $existingIndexes
    ): void {
        foreach ($rows as &$row) {
            if (!empty($row['errors'])) {
                continue;
            }

            $externalId = $row['reservation_external_id'];
            $fallbackKey = $this->buildReservationFallbackKey(
                (int) $row['room_id'],
                $row['start_date'],
                $row['end_date']
            );

            $existingId = null;

            if ($externalId !== null && isset($existingIndexes['external'][$externalId])) {
                $existingId = $existingIndexes['external'][$externalId];
            } elseif (isset($existingIndexes['fallback'][$fallbackKey])) {
                $existingId = $existingIndexes['fallback'][$fallbackKey];
            }

            $row['existing_import_id'] = $existingId;

            /*
             * Une réservation existante ayant le même identifiant externe
             * ou la même chambre/période sera mise à jour, pas dupliquée.
             */
        }
        unset($row);
    }

    private function markDuplicateReservationExternalIds(array &$rows): void
    {
        $indexes = [];

        foreach ($rows as $index => $row) {
            $externalId = $row['reservation_external_id'] ?? null;

            if ($externalId === null || $externalId === '') {
                continue;
            }

            $indexes[$externalId][] = $index;
        }

        foreach ($indexes as $matches) {
            if (count($matches) < 2) {
                continue;
            }

            foreach ($matches as $index) {
                $rows[$index]['errors'][] =
                    'Identifiant de réservation présent plusieurs fois dans le fichier.';
            }
        }
    }

    private function detectImportedReservationOverlaps(array &$rows): void
    {
        $count = count($rows);

        for ($i = 0; $i < $count; $i++) {
            if (!empty($rows[$i]['errors'])) {
                continue;
            }

            for ($j = $i + 1; $j < $count; $j++) {
                if (!empty($rows[$j]['errors'])) {
                    continue;
                }

                if ((int) $rows[$i]['room_id'] !== (int) $rows[$j]['room_id']) {
                    continue;
                }

                if ($this->reservationDatesOverlap(
                    $rows[$i]['start_date'],
                    $rows[$i]['end_date'],
                    $rows[$j]['start_date'],
                    $rows[$j]['end_date']
                )) {
                    $rows[$i]['errors'][] =
                        'Chevauchement avec une autre réservation du fichier pour cette chambre.';
                    $rows[$j]['errors'][] =
                        'Chevauchement avec une autre réservation du fichier pour cette chambre.';
                }
            }
        }
    }

    private function reservationDatesOverlap(
        string $startA,
        string $endA,
        string $startB,
        string $endB
    ): bool {
        /*
         * Intervalles semi-ouverts : la date de départ est exclusive.
         * Une arrivée le jour du départ précédent n'est donc pas un chevauchement.
         */
        return $startA < $endB && $endA > $startB;
    }

    private function buildExistingReservationIndexes(array $reservations): array
    {
        $external = [];
        $fallback = [];

        foreach ($reservations as $reservation) {
            $id = (int) ($reservation['id'] ?? 0);
            $externalId = $this->normalizeReservationExternalId(
                $reservation['reservation_external_id'] ?? null
            );

            if ($externalId !== null && $id > 0) {
                $external[$externalId] = $id;
            }

            if (
                !empty($reservation['room_id'])
                && !empty($reservation['start_date'])
                && !empty($reservation['end_date'])
                && $id > 0
            ) {
                $key = $this->buildReservationFallbackKey(
                    (int) $reservation['room_id'],
                    (string) $reservation['start_date'],
                    (string) $reservation['end_date']
                );

                $fallback[$key] = $id;
            }
        }

        return [
            'external' => $external,
            'fallback' => $fallback,
        ];
    }

    private function buildReservationFallbackKey(
        int $roomId,
        string $startDate,
        string $endDate
    ): string {
        return $roomId . '|' . $startDate . '|' . $endDate;
    }

    private function deriveBusinessStatusFromReservations(array $reservations): array
    {
        $today = (new DateTimeImmutable('today'))->format('Y-m-d');
        $tomorrow = (new DateTimeImmutable('tomorrow'))->format('Y-m-d');

        $byRoom = [];

        foreach ($reservations as $reservation) {
            $roomId = (int) ($reservation['room_id'] ?? 0);
            $start = (string) ($reservation['start_date'] ?? '');
            $end = (string) ($reservation['end_date'] ?? '');

            if ($roomId <= 0 || $start === '' || $end === '') {
                continue;
            }

            if (!isset($byRoom[$roomId])) {
                $byRoom[$roomId] = [
                    'room_id' => $roomId,
                    'has_checkout_today' => 0,
                    'has_arrival_today' => 0,
                    'has_arrival_tomorrow' => 0,
                    'is_stayover' => 0,
                    'occupancy_status' => 'vacant',
                ];
            }

            if ($end === $today) {
                $byRoom[$roomId]['has_checkout_today'] = 1;
            }

            if ($start === $today) {
                $byRoom[$roomId]['has_arrival_today'] = 1;
            }

            if ($start === $tomorrow) {
                $byRoom[$roomId]['has_arrival_tomorrow'] = 1;
            }

            if ($start < $today && $end > $today) {
                $byRoom[$roomId]['is_stayover'] = 1;
            }

            if ($start <= $today && $end > $today) {
                $byRoom[$roomId]['occupancy_status'] = 'occupied';
            }
        }

        foreach ($byRoom as &$status) {
            if ($status['has_checkout_today']) {
                $status['occupancy_status'] = 'checkout';
            } elseif ($status['is_stayover']) {
                $status['occupancy_status'] = 'stayover';
            }
        }
        unset($status);

        return array_values($byRoom);
    }

    /* =========================================================
     * IMPORT DES ÉTATS MÉTIER
     * ======================================================= */

    public function previewRoomBusinessStatusImport(
        int $hotelId,
        array $input
    ): array {
        $this->assertHotelId($hotelId);

        $prepared = $this->prepareBusinessStatusImport($hotelId, $input);

        return $this->buildPreviewResponse($prepared['rows']);
    }

    public function applyRoomBusinessStatusImport(
        int $hotelId,
        array $input
    ): array {
        $this->assertHotelId($hotelId);

        $prepared = $this->prepareBusinessStatusImport($hotelId, $input);

        $validRows = array_values(array_filter(
            $prepared['rows'],
            static fn (array $row): bool => empty($row['errors'])
        ));

        if ($validRows === []) {
            throw new RuntimeException(
                'Aucune ligne valide à importer. Consultez la prévisualisation.'
            );
        }

        $db = $this->repository->getConnection();

        try {
            $db->beginTransaction();

            $updated = 0;
            $stateUpdated = 0;
            $stateSkipped = 0;

            foreach ($validRows as $row) {
                $this->repository->upsertRoomBusinessStatus(
                    $hotelId,
                    $row['payload']
                );

                $updated++;

                $syncResult = $this->syncRoomStateFromBusinessStatus(
                    $hotelId,
                    $row['payload'],
                    $prepared['states_index'],
                    $prepared['rooms_touched_today']
                );

                if ($syncResult === 'updated') {
                    $stateUpdated++;
                } elseif ($syncResult === 'skipped') {
                    $stateSkipped++;
                }
            }

            $db->commit();

            return [
                'updated' => $updated,
                'invalid' => count($prepared['rows']) - count($validRows),
                'room_states_updated' => $stateUpdated,
                'room_states_skipped' => $stateSkipped,
            ];
        } catch (Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }

            throw $exception;
        }
    }

    private function prepareBusinessStatusImport(
        int $hotelId,
        array $input
    ): array {
        $profile = $this->findProfileFromInput($hotelId, $input);

        $config = $this->mergeConfig(
            $this->defaultImportConfig(),
            $profile['config'] ?? [],
            $input['config'] ?? []
        );

        $rows = $this->normalizeImportRows($input['rows'] ?? $input['data'] ?? []);

        if ($rows === []) {
            throw new RuntimeException('Le fichier ne contient aucune ligne à importer.');
        }

        $roomIndex = $this->buildHotelRoomIndex(
            $this->repository->getHotelRooms($hotelId)
        );

        $preparedRows = [];

        foreach ($rows as $index => $sourceRow) {
            $roomValue = $this->getMappedRowValue(
                $sourceRow,
                $config['room_column'] ?? null,
                ['room', 'room_number', 'roomnumber', 'chambre', 'numero_chambre', 'num_chambre']
            );

            $match = $this->resolveRoomImportRow($roomValue, $roomIndex);
            $errors = [];

            if (trim((string) ($roomValue ?? '')) === '') {
                $errors[] = 'Numéro de chambre manquant.';
            } elseif (($match['status'] ?? '') === 'not_found') {
                $errors[] = 'Chambre introuvable dans cet hôtel.';
            } elseif (($match['status'] ?? '') === 'ambiguous') {
                $errors[] = 'Plusieurs chambres correspondent à cette valeur.';
            }

            $payload = null;

            if ($match['status'] === 'matched') {
                $payload = $this->extractBusinessStatusPayload(
                    $sourceRow,
                    $config,
                    (int) $match['room_id']
                );
            }

            $preparedRows[] = [
                'line' => $index + 1,
                'room_number_raw' => trim((string) ($roomValue ?? '')),
                'room_id' => $match['room_id'] ?? null,
                'payload' => $payload,
                'errors' => $errors,
                'source' => $sourceRow,
            ];
        }

        return [
            'rows' => $preparedRows,
            'states_index' => $this->buildRoomStatesIndex(
                $this->repository->getRoomStates()
            ),
            'rooms_touched_today' => $this->repository->getRoomsTouchedToday($hotelId),
        ];
    }

    private function extractBusinessStatusPayload(
        array $sourceRow,
        array $config,
        int $roomId
    ): array {
        $checkout = $this->getMappedRowValue(
            $sourceRow,
            $config['checkout_today_column'] ?? null,
            ['has_checkout_today', 'checkout_today', 'checkout', 'depart_aujourdhui', 'depart_today']
        );

        $arrival = $this->getMappedRowValue(
            $sourceRow,
            $config['arrival_today_column'] ?? null,
            ['has_arrival_today', 'arrival_today', 'arrival', 'arrivee_aujourdhui', 'arrivee_today']
        );

        $arrivalTomorrow = $this->getMappedRowValue(
            $sourceRow,
            $config['arrival_tomorrow_column'] ?? null,
            ['has_arrival_tomorrow', 'arrival_tomorrow', 'arrivee_demain', 'arrival_next_day']
        );

        $stayover = $this->getMappedRowValue(
            $sourceRow,
            $config['stayover_column'] ?? null,
            ['is_stayover', 'stayover', 'sejour', 'en_sejour']
        );

        $occupancy = $this->getMappedRowValue(
            $sourceRow,
            $config['occupancy_status_column'] ?? null,
            ['occupancy_status', 'occupancy', 'status', 'occupation', 'statut_occupation']
        );

        return [
            'room_id' => $roomId,
            'has_checkout_today' => $this->normalizeBooleanValue($checkout),
            'has_arrival_today' => $this->normalizeBooleanValue($arrival),
            'has_arrival_tomorrow' => $this->normalizeBooleanValue($arrivalTomorrow),
            'is_stayover' => $this->normalizeBooleanValue($stayover),
            'occupancy_status' => $this->normalizeOccupancyValue($occupancy),
        ];
    }

    private function syncRoomStateFromBusinessStatus(
        int $hotelId,
        array $payload,
        array $statesIndex,
        array $roomsTouchedToday
    ): string {
        $roomId = (int) ($payload['room_id'] ?? 0);

        if ($roomId <= 0) {
            return 'skipped';
        }

        $mustMarkClean = !empty($payload['has_checkout_today']);

        if (
            !$mustMarkClean
            && $this->occupancyMeansOccupied($payload['occupancy_status'] ?? '')
        ) {
            if (isset($roomsTouchedToday[$roomId])) {
                return 'skipped';
            }

            $mustMarkClean = true;
        }

        if (!$mustMarkClean) {
            return 'skipped';
        }

        $targetStateId = $this->resolveRoomStateId(
            $statesIndex,
            ['à nettoyer', 'a nettoyer', 'to clean', 'dirty']
        );

        if ($targetStateId === null) {
            $targetStateId = 1;
        }

        $currentStateId = $this->repository->getRoomStateId($roomId, $hotelId);

        if ($currentStateId === $targetStateId) {
            return 'skipped';
        }

        $this->repository->updateRoomState($roomId, $hotelId, $targetStateId);

        return 'updated';
    }

    /* =========================================================
     * RÉSOLUTION DES CHAMBRES ET ÉTATS
     * ======================================================= */

    private function buildHotelRoomIndex(array $rooms): array
    {
        $index = [];

        foreach ($rooms as $room) {
            $roomId = (int) ($room['room_id'] ?? $room['id'] ?? 0);
            $number = trim((string) ($room['room'] ?? $room['room_number'] ?? ''));

            if ($roomId <= 0 || $number === '') {
                continue;
            }

            $key = $this->normalizeRoomIdentifier($number);
            $index[$key][] = $roomId;
        }

        return $index;
    }

    private function resolveRoomImportRow($value, array $roomIndex): array
    {
        $key = $this->normalizeRoomIdentifier((string) ($value ?? ''));

        if ($key === '' || !isset($roomIndex[$key])) {
            return ['status' => 'not_found', 'room_id' => null];
        }

        if (count($roomIndex[$key]) > 1) {
            return ['status' => 'ambiguous', 'room_id' => null];
        }

        return [
            'status' => 'matched',
            'room_id' => (int) $roomIndex[$key][0],
        ];
    }

    private function buildRoomStatesIndex(array $states): array
    {
        $index = [];

        foreach ($states as $state) {
            $id = (int) ($state['id'] ?? 0);
            $name = (string) ($state['name'] ?? '');

            if ($id > 0 && $name !== '') {
                $index[$this->normalizeStateNameKey($name)] = $id;
            }
        }

        return $index;
    }

    private function resolveRoomStateId(array $statesIndex, array $aliases): ?int
    {
        foreach ($aliases as $alias) {
            $key = $this->normalizeStateNameKey($alias);

            if (isset($statesIndex[$key])) {
                return (int) $statesIndex[$key];
            }
        }

        return null;
    }

    private function normalizeStateNameKey(string $value): string
    {
        $value = trim(mb_strtolower($value, 'UTF-8'));

        $value = strtr($value, [
            'à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a',
            'ç' => 'c',
            'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
            'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
            'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o',
            'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u',
        ]);

        return preg_replace('/[^a-z0-9]+/', '', $value) ?? '';
    }

    private function occupancyMeansOccupied(string $value): bool
    {
        return in_array(
            $this->normalizeStateNameKey($value),
            ['occupied', 'occupe', 'occupee', 'stayover', 'sejour', 'inhouse'],
            true
        );
    }

    /* =========================================================
     * CONFIGURATION ET NORMALISATION
     * ======================================================= */

    private function findProfileFromInput(int $hotelId, array $input): ?array
    {
        $profileId = (int) ($input['profile_id'] ?? 0);

        if ($profileId <= 0) {
            return null;
        }

        $profile = $this->repository->findHotelImportProfile($profileId, $hotelId);

        if ($profile === null) {
            throw new RuntimeException('Le profil d’import demandé est introuvable pour cet hôtel.');
        }

        return [
            'id' => (int) $profile['id'],
            'date_format' => $profile['date_format'] ?? 'Y-m-d',
            'config' => $this->decodeImportConfig($profile['config_json'] ?? null),
        ];
    }

    private function defaultImportConfig(): array
    {
        return [
            'room_column' => 'room',
            'checkout_today_column' => 'has_checkout_today',
            'arrival_today_column' => 'has_arrival_today',
            'arrival_tomorrow_column' => 'has_arrival_tomorrow',
            'stayover_column' => 'is_stayover',
            'occupancy_status_column' => 'occupancy_status',
        ];
    }

    private function defaultReservationImportConfig(): array
    {
        return [
            'room_column' => 'room',
            'start_date_column' => 'start_date',
            'end_date_column' => 'end_date',
            'reservation_id_column' => 'reservation_id',
            'date_format' => 'Y-m-d',
        ];
    }

    private function normalizeConfigObject($config): array
    {
        if (is_string($config)) {
            $decoded = json_decode($config, true);
            $config = is_array($decoded) ? $decoded : [];
        }

        if (!is_array($config)) {
            return [];
        }

        return $config;
    }

    private function decodeImportConfig($config): array
    {
        return $this->normalizeConfigObject($config);
    }

    private function mergeConfig(array ...$configs): array
    {
        $merged = [];

        foreach ($configs as $config) {
            foreach ($config as $key => $value) {
                if ($value !== null && $value !== '') {
                    $merged[$key] = $value;
                }
            }
        }

        return $merged;
    }

    private function normalizeImportRows($rows): array
    {
        if (!is_array($rows)) {
            return [];
        }

        $normalized = [];

        foreach ($rows as $row) {
            if (is_object($row)) {
                $row = (array) $row;
            }

            if (is_array($row)) {
                $normalized[] = $row;
            }
        }

        return $normalized;
    }

    private function getMappedRowValue(
        array $row,
        ?string $configuredColumn,
        array $aliases = []
    ) {
        if ($configuredColumn !== null && $configuredColumn !== '') {
            if (array_key_exists($configuredColumn, $row)) {
                return $row[$configuredColumn];
            }

            $configuredKey = $this->normalizeColumnKey($configuredColumn);

            foreach ($row as $key => $value) {
                if ($this->normalizeColumnKey((string) $key) === $configuredKey) {
                    return $value;
                }
            }
        }

        $normalizedRow = [];

        foreach ($row as $key => $value) {
            $normalizedRow[$this->normalizeColumnKey((string) $key)] = $value;
        }

        foreach ($aliases as $alias) {
            $key = $this->normalizeColumnKey($alias);

            if (array_key_exists($key, $normalizedRow)) {
                return $normalizedRow[$key];
            }
        }

        return null;
    }

    private function normalizeColumnKey(string $value): string
    {
        return strtolower(
            preg_replace('/[^a-zA-Z0-9]+/', '', trim($value)) ?? ''
        );
    }

    private function normalizeRoomIdentifier(string $value): string
    {
        $value = mb_strtolower(trim($value), 'UTF-8');

        $value = strtr($value, [
            'à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a',
            'ç' => 'c',
            'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
            'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
            'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o',
            'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u',
        ]);

        return preg_replace('/[^a-z0-9]+/', '', $value) ?? '';
    }

    private function normalizeBooleanValue($value): int
    {
        if (is_bool($value)) {
            return $value ? 1 : 0;
        }

        $normalized = $this->normalizeStateNameKey((string) $value);

        if (in_array($normalized, ['1', 'true', 'yes', 'oui', 'y', 'x', 'checkout'], true)) {
            return 1;
        }

        return 0;
    }

    private function normalizeOccupancyValue($value): string
    {
        $normalized = $this->normalizeStateNameKey((string) $value);

        if (in_array($normalized, ['occupied', 'occupe', 'occupee', 'inhouse'], true)) {
            return 'occupied';
        }

        if (in_array($normalized, ['stayover', 'sejour', 'ensejour'], true)) {
            return 'stayover';
        }

        if (in_array($normalized, ['checkout', 'depart', 'departaujourdhui'], true)) {
            return 'checkout';
        }

        return 'vacant';
    }

    private function normalizeReservationExternalId($value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function normalizeImportDateValue($value, string $preferredFormat): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        $value = trim((string) $value);

        $formats = array_values(array_unique(array_filter([
            $preferredFormat,
            'Y-m-d',
            'd/m/Y',
            'm/d/Y',
            'd.m.Y',
            'Y/m/d',
            'd-m-Y',
            'm-d-Y',
        ])));

        foreach ($formats as $format) {
            $date = DateTimeImmutable::createFromFormat('!' . $format, $value);

            if ($date instanceof DateTimeImmutable) {
                $errors = DateTimeImmutable::getLastErrors();

                if (
                    $errors === false
                    || ($errors['warning_count'] === 0 && $errors['error_count'] === 0)
                ) {
                    return $date->format('Y-m-d');
                }
            }
        }

        $timestamp = strtotime($value);

        return $timestamp === false
            ? null
            : date('Y-m-d', $timestamp);
    }

    private function buildPreviewResponse(array $rows): array
    {
        $valid = 0;
        $invalid = 0;

        foreach ($rows as $row) {
            if (empty($row['errors'])) {
                $valid++;
            } else {
                $invalid++;
            }
        }

        return [
            'total' => count($rows),
            'valid' => $valid,
            'invalid' => $invalid,
            'rows' => $rows,
        ];
    }

    private function assertHotelId(int $hotelId): void
    {
        if ($hotelId <= 0) {
            throw new RuntimeException('Identifiant hôtel invalide.');
        }
    }
}
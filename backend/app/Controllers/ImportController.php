<?php

/**
 * Reçoit les opérations du domaine Imports et délègue leur traitement à ImportService.
 */

namespace App\Controllers;

use App\Services\ImportService;

class ImportController
{
    private ImportService $service;

    public function __construct(?ImportService $service = null)
    {
        $this->service = $service ?? new ImportService();
    }

    /**
     * Liste les profils d'import d'un hôtel.
     */
    public function listHotelImportProfiles(int $hotelId): array
    {
        return $this->service->listHotelImportProfiles($hotelId);
    }

    /**
     * Crée ou modifie un profil d'import.
     */
    public function saveHotelImportProfile(
        int $hotelId,
        array $input
    ): array {
        $profileId = $this->service->saveHotelImportProfile(
            $input,
            $hotelId
        );

        return [
            'id' => $profileId,
        ];
    }

    /**
     * Prévisualise l'import des réservations avant application.
     */
    public function previewRoomReservationImport(
        int $hotelId,
        array $input
    ): array {
        return $this->service->previewRoomReservationImport(
            $hotelId,
            $input
        );
    }

    /**
     * Applique l'import des réservations.
     */
    public function applyRoomReservationImport(
        int $hotelId,
        array $input
    ): array {
        return $this->service->applyRoomReservationImport(
            $hotelId,
            $input
        );
    }

    /**
     * Prévisualise l'import des états métier des chambres.
     */
    public function previewRoomBusinessStatusImport(
        int $hotelId,
        array $input
    ): array {
        return $this->service->previewRoomBusinessStatusImport(
            $hotelId,
            $input
        );
    }

    /**
     * Applique l'import des états métier des chambres.
     */
    public function applyRoomBusinessStatusImport(
        int $hotelId,
        array $input
    ): array {
        return $this->service->applyRoomBusinessStatusImport(
            $hotelId,
            $input
        );
    }
}
<?php
/**
 * Gestion des fichiers et des enregistrements des photos d'incidents.
 */
namespace App\Services;

use App\Repositories\PhotoIncidentRepository;
use DomainException;
use Throwable;

class PhotoIncidentService
{
    private const MAX_SIZE = 5242880;
    private const MAX_WIDTH = 1600;
    private const IMAGE_QUALITY = 75;

    private const ALLOWED_MIME_TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
    ];

    private string $baseDirectory;

    public function __construct(
        private PhotoIncidentRepository $repository
    ) {
        $this->baseDirectory =
            dirname(__DIR__, 2)
            . '/public/db/incidents/photosincident/images/';
    }

    public function listByIncident(int $incidentId): array
    {
        $this->validateId($incidentId);

        return $this->repository->findByIncidentId($incidentId);
    }

    public function upload(int $incidentId, array $files): array
    {
        $this->validateId($incidentId);

        $this->ensureIncidentDirectory($incidentId);

        $files = $this->normalizeFiles($files);

        $uploaded = [];

        foreach ($files as $file) {
            if (!$this->isValidUploadedFile($file)) {
                continue;
            }

            $tmpName = $file['tmp_name'];

            $imageInfo = @getimagesize($tmpName);

            if ($imageInfo === false) {
                continue;
            }

            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $realMime = $finfo->file($tmpName);

            if (!isset(self::ALLOWED_MIME_TYPES[$realMime])) {
                continue;
            }

            $extension = self::ALLOWED_MIME_TYPES[$realMime];

            $fileName = bin2hex(random_bytes(16)) . '.' . $extension;

            $targetPath = $this->baseDirectory
                . $incidentId . '/'
                . $fileName;

            if (!move_uploaded_file($tmpName, $targetPath)) {
                error_log('Impossible de déplacer une photo d’incident.');
                continue;
            }

            try {
                $this->resizeAndCompress($targetPath, $realMime);

                $relativePath = 'photosincident/images/'
                    . $incidentId . '/'
                    . $fileName;

                $photoId = $this->repository->create(
                    $relativePath,
                    $incidentId
                );

                $uploaded[] = [
                    'id' => $photoId,
                    'photo_url' => $relativePath,
                ];
            } catch (Throwable $e) {
                if (is_file($targetPath)) {
                    unlink($targetPath);
                }

                throw $e;
            }
        }

        if (empty($uploaded)) {
            throw new DomainException(
                "Aucune photo valide n'a pu être enregistrée."
            );
        }

        return $uploaded;
    }

    public function delete(int $photoId): void
    {
        $this->validateId($photoId);

        $photo = $this->repository->findById($photoId);

        if ($photo === null) {
            throw new DomainException("Photo introuvable.");
        }

        $incidentId = (int) $photo['incident_id'];
        $fileName = basename($photo['photo_url']);

        // Le chemin est reconstruit à partir de l'ID incident et du nom.
        // On ne fait jamais confiance à un chemin fourni par le client.
        $expectedPrefix = 'photosincident/images/' . $incidentId . '/';

        if (
            !str_starts_with($photo['photo_url'], $expectedPrefix)
            || $fileName === ''
            || $fileName === '.'
            || $fileName === '..'
        ) {
            throw new DomainException(
                "Le chemin de la photo enregistrée est invalide."
            );
        }

        $filePath = $this->baseDirectory
            . $incidentId . '/'
            . $fileName;

        if (!$this->repository->delete($photoId)) {
            throw new DomainException(
                "La photo n'a pas pu être supprimée."
            );
        }

        if (is_file($filePath) && !unlink($filePath)) {
            error_log(
                'Impossible de supprimer le fichier photo : ' . $filePath
            );
        }
    }

    private function normalizeFiles(array $files): array
    {
        if (!isset($files['name'])) {
            return [];
        }

        if (!is_array($files['name'])) {
            return [$files];
        }

        $normalized = [];

        foreach ($files['name'] as $index => $name) {
            $normalized[] = [
                'name' => $name,
                'type' => $files['type'][$index] ?? '',
                'tmp_name' => $files['tmp_name'][$index] ?? '',
                'error' => $files['error'][$index] ?? UPLOAD_ERR_NO_FILE,
                'size' => $files['size'][$index] ?? 0,
            ];
        }

        return $normalized;
    }

    private function isValidUploadedFile(array $file): bool
    {
        return
            ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK
            && isset($file['tmp_name'], $file['size'])
            && is_uploaded_file($file['tmp_name'])
            && (int) $file['size'] > 0
            && (int) $file['size'] <= self::MAX_SIZE;
    }

    private function ensureIncidentDirectory(int $incidentId): void
    {
        $directory = $this->baseDirectory . $incidentId . '/';

        if (
            !is_dir($directory)
            && !mkdir($directory, 0755, true)
            && !is_dir($directory)
        ) {
            throw new DomainException(
                "Impossible de créer le dossier des photos."
            );
        }
    }


    private function resizeAndCompress(
        string $filePath,
        string $mime
    ): void {
        if (!extension_loaded('gd')) {
            throw new DomainException(
                "L'extension GD de PHP est nécessaire pour traiter les photos."
            );
        }

        $info = getimagesize($filePath);

        if ($info === false) {
            throw new DomainException("Image invalide.");
        }

        [$width, $height] = $info;

        $source = match ($mime) {
            'image/jpeg' => imagecreatefromjpeg($filePath),
            'image/png' => imagecreatefrompng($filePath),
            default => false,
        };

        if ($source === false) {
            throw new DomainException(
                "Impossible de lire le fichier image."
            );
        }

        if ($width > self::MAX_WIDTH) {
            $newWidth = self::MAX_WIDTH;
            $newHeight = (int) round(
                $height * ($newWidth / $width)
            );

            $destination = imagecreatetruecolor(
                $newWidth,
                $newHeight
            );

            if ($mime === 'image/png') {
                imagealphablending($destination, false);
                imagesavealpha($destination, true);
            }

            imagecopyresampled(
                $destination,
                $source,
                0,
                0,
                0,
                0,
                $newWidth,
                $newHeight,
                $width,
                $height
            );

            $source = $destination;
        }

        if ($mime === 'image/jpeg') {
            imagejpeg($source, $filePath, self::IMAGE_QUALITY);
        } else {
            $compression = 9 - (int) floor(
                self::IMAGE_QUALITY / 11
            );

            imagepng($source, $filePath, $compression);
        }
    }


    private function validateId(mixed $value): int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT);

        if ($id === false || $id <= 0) {
            throw new DomainException("Identifiant invalide.");
        }

        return $id;
    }


    public function findPhoto(int $photoId): array
    {
        $this->validateId($photoId);

        $photo = $this->repository->findById($photoId);

        if ($photo === null) {
            throw new DomainException("Photo introuvable.");
        }

        return $photo;
    }
}
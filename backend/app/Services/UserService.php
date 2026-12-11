<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\UserRepository;
use App\Repositories\WorkerRepository;
use App\Repositories\SessionRepository;
use InvalidArgumentException;
use OutOfBoundsException;
use RuntimeException;
use Throwable;

final class UserService
{
    private UserRepository $userRepository;
    private WorkerRepository $workerRepository;
    private SessionRepository $sessionRepository;

    public function __construct()
    {
        $this->userRepository = new UserRepository();
        $this->workerRepository = new WorkerRepository();
        $this->sessionRepository = new SessionRepository();
    }

    /**
     * Modifie le username du compte associé à un employé.
     */
    public function updateUsername(
        int $workerId,
        int $companyId,
        string $username
    ): void {
        $userId = $this->getWorkerUserId($workerId, $companyId);

        $username = trim($username);

        if ($username === '') {
            throw new InvalidArgumentException(
                'Le username est obligatoire.'
            );
        }

        if (mb_strlen($username) > 100) {
            throw new InvalidArgumentException(
                'Le username ne peut pas dépasser 100 caractères.'
            );
        }

        if ($this->userRepository->usernameExists($username, $userId)) {
            throw new InvalidArgumentException(
                'Ce username est déjà utilisé.'
            );
        }

        $this->userRepository->updateUsername($userId, $username);
    }

    /**
     * Modifie le mot de passe du compte associé à un employé.
     */
    public function updatePassword(
        int $workerId,
        int $companyId,
        ?string $currentPassword,
        string $newPassword,
        int $authenticatedWorkerId,
        string $currentTokenHash
    ): void {
        $userId = $this->getWorkerUserId($workerId, $companyId);

        $isOwnAccount = $workerId === $authenticatedWorkerId;

        // Validation du nouveau mot de passe.
        if (trim($newPassword) === '') {
            throw new InvalidArgumentException(
                'Le nouveau mot de passe est obligatoire.'
            );
        }

        if (strlen($newPassword) < 4) {
            throw new InvalidArgumentException(
                'Le nouveau mot de passe doit contenir au moins 4 caractères.'
            );
        }

        // Vérification de l'ancien mot de passe uniquement pour son propre compte.
        if ($isOwnAccount) {
            if (
                $currentPassword === null
                || trim($currentPassword) === ''
            ) {
                throw new InvalidArgumentException(
                    'Le mot de passe actuel est obligatoire.'
                );
            }

            $currentPasswordHash =
                $this->userRepository->findPasswordHashByUserId($userId);

            if (
                $currentPasswordHash === null
                || !password_verify($currentPassword, $currentPasswordHash)
            ) {
                throw new InvalidArgumentException(
                    'Le mot de passe actuel est incorrect.'
                );
            }

            if (password_verify($newPassword, $currentPasswordHash)) {
                throw new InvalidArgumentException(
                    'Le nouveau mot de passe doit être différent du mot de passe actuel.'
                );
            }
        }

        // Génération du nouveau hash.
        $passwordHash = password_hash(
            $newPassword,
            PASSWORD_DEFAULT
        );

        if ($passwordHash === false) {
            throw new RuntimeException(
                'Impossible de sécuriser le nouveau mot de passe.'
            );
        }

        // Mise à jour du mot de passe.
        $this->userRepository->updatePassword(
            $userId,
            $passwordHash
        );

        // Gestion des sessions selon le compte modifié.
        if ($isOwnAccount) {
            // Conserve la session actuelle de l'Admin.
            $this->sessionRepository->revokeAllExceptTokenHash(
                $userId,
                $currentTokenHash
            );
        } else {
            // Révoque toutes les sessions de l'employé concerné.
            $this->sessionRepository->revokeAllByUserId($userId);
        }
    }

    /**
     * Enregistre ou remplace la photo de profil de l'employé connecté.
     *
     * @return array{photo_url: string}
     */
    public function uploadProfilePhoto(
        int $workerId,
        int $companyId,
        array $file
    ): array {
        $userId = $this->getWorkerUserId($workerId, $companyId);

        if (
            !isset($file['error'])
            || is_array($file['error'])
        ) {
            throw new InvalidArgumentException(
                'Fichier photo invalide.'
            );
        }

        if ($file['error'] !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException(
                $this->getUploadErrorMessage((int) $file['error'])
            );
        }

        if (
            empty($file['tmp_name'])
            || !is_uploaded_file($file['tmp_name'])
        ) {
            throw new InvalidArgumentException(
                'Le fichier reçu est invalide.'
            );
        }

        if (
            !isset($file['size'])
            || (int) $file['size'] <= 0
            || (int) $file['size'] > 5 * 1024 * 1024
        ) {
            throw new InvalidArgumentException(
                'La photo doit peser au maximum 5 Mo.'
            );
        }

        $imageInfo = @getimagesize($file['tmp_name']);

        if ($imageInfo === false) {
            throw new InvalidArgumentException(
                'Le fichier transmis n’est pas une image valide.'
            );
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']);

        $allowedMime = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
        ];

        if (!isset($allowedMime[$mime])) {
            throw new InvalidArgumentException(
                'Seules les images JPEG et PNG sont autorisées.'
            );
        }

        if (
            !function_exists('imagecreatefromjpeg')
            || !function_exists('imagecreatefrompng')
        ) {
            throw new RuntimeException(
                'L’extension PHP GD est nécessaire pour traiter les photos.'
            );
        }

        $extension = $allowedMime[$mime];

        // backend/public/db/users/photosuser/images/{user_id}/
        $backendDirectory = dirname(__DIR__, 2);

        $userDirectory = $backendDirectory
            . '/public/db/users/photosuser/images/'
            . $userId;

        if (
            !is_dir($userDirectory)
            && !mkdir($userDirectory, 0755, true)
            && !is_dir($userDirectory)
        ) {
            throw new RuntimeException(
                'Impossible de créer le dossier de la photo.'
            );
        }

        $targetFileName = 'profile_' . bin2hex(random_bytes(6)) . '.' . $extension;
        $targetPath = $userDirectory . '/' . $targetFileName;

        $temporaryPath = $userDirectory
            . '/upload_' . bin2hex(random_bytes(8))
            . '.' . $extension;

        $oldPhoto = $this->userRepository->findPhotoByUserId($userId);

        try {
            if (!move_uploaded_file(
                $file['tmp_name'],
                $temporaryPath
            )) {
                throw new RuntimeException(
                    'Impossible de déplacer le fichier reçu.'
                );
            }

            $this->resizeAndCompressImage(
                $temporaryPath,
                $mime
            );

            // Remplacement du fichier physique.
            if (!rename($temporaryPath, $targetPath)) {
                throw new RuntimeException(
                    'Impossible d’enregistrer la photo.'
                );
            }

            $relativePath = 'photosuser/images/'
                . $userId . '/'
                . $targetFileName;

            // Enregistrement ou mise à jour de la référence en base.
            $this->userRepository->savePhoto(
                $userId,
                $relativePath
            );

            // Suppression de l'ancienne photo si son chemin est différent.
            if (
                $oldPhoto !== null
                && $oldPhoto['photo_url'] !== $relativePath
            ) {
                $this->deletePhysicalPhoto(
                    $backendDirectory,
                    $oldPhoto['photo_url']
                );
            }

            // Supprime les anciennes photos après l'enregistrement en base.
            foreach (glob($userDirectory . '/*') ?: [] as $oldFile) {
                if (is_file($oldFile) && $oldFile !== $targetPath) {
                    @unlink($oldFile);
                }
            }

            return [
                'photo_url' => $relativePath,
            ];

        } catch (Throwable $exception) {
            if (is_file($temporaryPath)) {
                @unlink($temporaryPath);
            }
        
            if (is_file($targetPath)) {
                @unlink($targetPath);
            }
        
            throw $exception;
        }
    }

    /**
     * Redimensionne et compresse une image.
     */
    private function resizeAndCompressImage(
        string $filePath,
        string $mime,
        int $maxWidth = 1600,
        int $quality = 75
    ): void {
        $imageInfo = getimagesize($filePath);

        if ($imageInfo === false) {
            throw new RuntimeException(
                'Impossible de lire les dimensions de la photo.'
            );
        }

        [$width, $height] = $imageInfo;

        $source = $mime === 'image/jpeg'
            ? imagecreatefromjpeg($filePath)
            : imagecreatefrompng($filePath);

        if ($source === false) {
            throw new RuntimeException(
                'Impossible de traiter la photo.'
            );
        }

        $newWidth = min($width, $maxWidth);
        $newHeight = (int) round(
            $height * ($newWidth / $width)
        );

        $destination = imagecreatetruecolor(
            $newWidth,
            $newHeight
        );

        if ($destination === false) {
            imagedestroy($source);

            throw new RuntimeException(
                'Impossible de redimensionner la photo.'
            );
        }

        if ($mime === 'image/png') {
            imagealphablending($destination, false);
            imagesavealpha($destination, true);

            $transparent = imagecolorallocatealpha(
                $destination,
                0,
                0,
                0,
                127
            );

            imagefilledrectangle(
                $destination,
                0,
                0,
                $newWidth,
                $newHeight,
                $transparent
            );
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

        $saved = $mime === 'image/jpeg'
            ? imagejpeg($destination, $filePath, $quality)
            : imagepng(
                $destination,
                $filePath,
                (int) (9 - floor($quality / 11))
            );

        imagedestroy($source);
        imagedestroy($destination);

        if (!$saved) {
            throw new RuntimeException(
                'Impossible de compresser la photo.'
            );
        }
    }

    /**
     * Supprime un ancien fichier photo en vérifiant son chemin.
     */
    private function deletePhysicalPhoto(
        string $backendDirectory,
        string $relativePath
    ): void {
        $expectedPrefix = 'photosuser/images/';

        if (!str_starts_with($relativePath, $expectedPrefix)) {
            return;
        }

        $relativePath = str_replace('\\', '/', $relativePath);

        if (str_contains($relativePath, '..')) {
            return;
        }

        $filePath = $backendDirectory
            . '/public/db/users/'
            . $relativePath;

        if (is_file($filePath)) {
            @unlink($filePath);
        }
    }

    /**
     * Retourne un message adapté à l'erreur d'upload PHP.
     */
    private function getUploadErrorMessage(int $error): string
    {
        return match ($error) {
            UPLOAD_ERR_INI_SIZE,
            UPLOAD_ERR_FORM_SIZE =>
                'La photo dépasse la taille maximale autorisée.',
            UPLOAD_ERR_PARTIAL =>
                'La photo n’a été reçue que partiellement.',
            UPLOAD_ERR_NO_FILE =>
                'Aucune photo reçue.',
            UPLOAD_ERR_NO_TMP_DIR =>
                'Le dossier temporaire est indisponible.',
            UPLOAD_ERR_CANT_WRITE =>
                'Impossible d’écrire le fichier reçu.',
            UPLOAD_ERR_EXTENSION =>
                'L’upload a été bloqué par une extension PHP.',
            default =>
                'Une erreur est survenue pendant l’upload.',
        };
    }

    /**
     * Retrouve le compte utilisateur associé à un employé
     * appartenant à l'entreprise authentifiée.
     */
    private function getWorkerUserId(
        int $workerId,
        int $companyId
    ): int {
        if ($workerId <= 0 || $companyId <= 0) {
            throw new InvalidArgumentException(
                'Identifiant employé ou entreprise invalide.'
            );
        }

        $worker = $this->workerRepository->findById(
            $workerId,
            $companyId
        );

        if ($worker === null) {
            throw new OutOfBoundsException(
                'Employé introuvable.'
            );
        }

        $userId = (int) ($worker['user_id'] ?? 0);

        if ($userId <= 0) {
            throw new OutOfBoundsException(
                'Aucun compte utilisateur associé à cet employé.'
            );
        }

        return $userId;
    }
}

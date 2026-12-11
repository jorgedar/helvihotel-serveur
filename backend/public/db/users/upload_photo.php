<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - USER PROFILE PHOTO UPLOAD
|--------------------------------------------------------------------------
| Permet à l'utilisateur connecté de modifier sa propre photo de profil.
| L'identité est récupérée depuis le jeton Bearer.
*/

require_once dirname(__DIR__, 3) . '/init.php';

use App\Controllers\UserController;
use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;

if (Request::getMethod() !== 'POST') {
    Response::error(
        'Méthode HTTP non autorisée.',
        405
    );
}

$user = AuthMiddleware::requireAuthenticated();

if (!isset($_FILES['photo']) || !is_array($_FILES['photo'])) {
    Response::error(
        'Fichier photo manquant.',
        400
    );
}

$controller = new UserController();

$controller->uploadPhoto(
    $user,
    $_FILES['photo']
);
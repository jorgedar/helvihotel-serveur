<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - AUTH LOGIN
|--------------------------------------------------------------------------
| Endpoint HTTP de connexion.
| Valide les identifiants reçus en JSON et délègue l'authentification
| à AuthService. Retourne le jeton Bearer et les informations utilisateur.
*/

require_once dirname(__DIR__, 3) . '/init.php';

use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Services\AuthService;

if (Request::getMethod() !== 'POST') {
    Response::error(
        'Méthode HTTP non autorisée.',
        405
    );
}

$data = Request::getJsonBody();

$errors = Validator::merge(
    Validator::required($data, ['username', 'password']),
    Validator::string($data['username'] ?? null, 'username', 100),
    Validator::string($data['password'] ?? null, 'password', 255)
);

if (!Validator::passes($errors)) {
    Response::error(
        'Les champs username et password sont obligatoires et doivent être valides.',
        400
    );
}

try {
    $authService = new AuthService();

    $result = $authService->login(
        $data['username'],
        $data['password']
    );

    Response::success(
        'Connexion réussie.',
        $result
    );

} catch (RuntimeException $exception) {

    $authenticationErrors = [
        'Identifiants invalides.',
        'Identifiants invalides ou compte désactivé.',
    ];

    if (in_array($exception->getMessage(), $authenticationErrors, true)) {
        Response::error(
            'Identifiants invalides ou compte désactivé.',
            401
        );
    }

    throw $exception;
}

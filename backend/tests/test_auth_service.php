<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - TEST AUTH SERVICE
|--------------------------------------------------------------------------
| Vérifie le fonctionnement du service d'authentification :
| connexion, validation du jeton, sessions multiples et déconnexion.
|
| Le test utilise un Admin rattaché à une entreprise sans hôtel.
| Il vérifie notamment la compatibilité avec le nouveau modèle workers :
| company_id obligatoire et hotel_id facultatif pour l'Admin.
|
| Les données temporaires sont annulées à la fin des tests.
|
| Exécution :
| php backend/tests/test_auth_service.php
*/

require_once dirname(__DIR__) . '/init.php';

use App\Core\Auth;
use App\Core\Authorization;
use App\Core\Database;
use App\Services\AuthService;

$pdo = Database::getConnection();

$testUsername = 'test_auth_' . bin2hex(random_bytes(5));
$testPassword = 'TestPassword_' . bin2hex(random_bytes(5));

$assertions = 0;
$exitCode = 0;

/**
 * Vérifie une condition, affiche le résultat et incrémente le compteur.
 */
function check(bool $condition, string $message): void
{
    global $assertions;

    if (!$condition) {
        throw new RuntimeException('ECHEC : ' . $message);
    }

    $assertions++;

    echo "OK - {$message}" . PHP_EOL;
}

/**
 * Vérifie qu'une opération déclenche bien une exception.
 */
function expectFailure(callable $callback, string $message): void
{
    $failed = false;

    try {
        $callback();
    } catch (Throwable $exception) {
        $failed = true;
    }

    check($failed, $message);
}

$previousAuthorization = $_SERVER['HTTP_AUTHORIZATION'] ?? null;

try {
    $pdo->beginTransaction();

    /*
    |--------------------------------------------------------------------------
    | Création des données de test
    |--------------------------------------------------------------------------
    */

    // Récupération d'une entreprise existante.
    $companyId = (int) $pdo->query(
        "SELECT id FROM companies ORDER BY id LIMIT 1"
    )->fetchColumn();

    check($companyId > 0, 'Une entreprise de test existe');

    // Vérification de l'existence du rôle Admin.
    $roleStmt = $pdo->prepare(
        "SELECT id
         FROM typesworker
         WHERE id = :role_id
         LIMIT 1"
    );

    $roleStmt->execute([
        'role_id' => Authorization::ROLE_ADMIN,
    ]);

    $roleId = (int) $roleStmt->fetchColumn();

    check(
        $roleId === Authorization::ROLE_ADMIN,
        'Le rôle Admin existe'
    );

    // Création du compte utilisateur.
    $passwordHash = password_hash(
        $testPassword,
        PASSWORD_DEFAULT
    );

    $userStmt = $pdo->prepare(
        "INSERT INTO users (username, password)
         VALUES (:username, :password)"
    );

    $userStmt->execute([
        'username' => $testUsername,
        'password' => $passwordHash,
    ]);

    $userId = (int) $pdo->lastInsertId();

    // Création d'un Admin sans hôtel de rattachement.
    $workerStmt = $pdo->prepare(
        "INSERT INTO workers (
            lastname,
            firstname,
            phone,
            email,
            is_active,
            user_id,
            type_worker_id,
            company_id,
            hotel_id
        ) VALUES (
            :lastname,
            :firstname,
            :phone,
            :email,
            1,
            :user_id,
            :type_worker_id,
            :company_id,
            NULL
        )"
    );

    $workerStmt->execute([
        'lastname' => 'Test',
        'firstname' => 'Auth',
        'phone' => '000000000',
        'email' => $testUsername . '@example.test',
        'user_id' => $userId,
        'type_worker_id' => $roleId,
        'company_id' => $companyId,
    ]);

    $workerId = (int) $pdo->lastInsertId();

    check(
        $workerId > 0,
        'Admin de test créé sans hôtel'
    );

    /*
    |--------------------------------------------------------------------------
    | Initialisation du service
    |--------------------------------------------------------------------------
    */

    $service = new AuthService();

    /*
    |--------------------------------------------------------------------------
    | Test 1 : connexion
    |--------------------------------------------------------------------------
    */

    $login = $service->login(
        $testUsername,
        $testPassword
    );

    check(
        isset($login['token']) && $login['token'] !== '',
        'Connexion réussie et jeton généré'
    );

    check(
        $login['user']['user_id'] === $userId,
        'Identifiant utilisateur correct'
    );

    check(
        $login['user']['worker_id'] === $workerId,
        'Identifiant employé correct'
    );

    check(
        $login['user']['type_worker_id'] === Authorization::ROLE_ADMIN,
        'Rôle Admin correctement récupéré'
    );

    check(
        $login['user']['company_id'] === $companyId,
        'Entreprise correctement récupérée'
    );

    check(
        $login['user']['hotel_id'] === null,
        'Admin sans hôtel correctement identifié'
    );

    check(
        $login['user']['hotel_name'] === null,
        'Nom de l’hôtel absent pour un Admin sans hôtel'
    );

    check(
        !isset($login['user']['password']),
        'Mot de passe absent des données retournées'
    );

    /*
    |--------------------------------------------------------------------------
    | Test 2 : vérification du hash en base
    |--------------------------------------------------------------------------
    */

    $tokenHash = Auth::hashToken($login['token']);

    $sessionStmt = $pdo->prepare(
        "SELECT id, token_hash
         FROM user_sessions
         WHERE user_id = :user_id
           AND token_hash = :token_hash"
    );

    $sessionStmt->execute([
        'user_id' => $userId,
        'token_hash' => $tokenHash,
    ]);

    $session = $sessionStmt->fetch();

    check(
        $session !== false,
        'Session enregistrée en base'
    );

    check(
        hash_equals($tokenHash, $session['token_hash']),
        'Seul le hash du jeton est enregistré'
    );

    /*
    |--------------------------------------------------------------------------
    | Test 3 : mauvais mot de passe
    |--------------------------------------------------------------------------
    */

    expectFailure(
        fn() => $service->login(
            $testUsername,
            'WrongPassword'
        ),
        'Un mauvais mot de passe est refusé'
    );

    /*
    |--------------------------------------------------------------------------
    | Test 4 : authentification Bearer
    |--------------------------------------------------------------------------
    */

    $_SERVER['HTTP_AUTHORIZATION'] =
        'Bearer ' . $login['token'];

    $authenticatedUser = $service->authenticate();

    check(
        $authenticatedUser !== null,
        'Authentification Bearer réussie'
    );

    check(
        $authenticatedUser['user_id'] === $userId,
        'Utilisateur authentifié correctement identifié'
    );

    check(
        $authenticatedUser['company_id'] === $companyId,
        'Entreprise conservée après authentification'
    );

    check(
        $authenticatedUser['hotel_id'] === null,
        'Admin sans hôtel conservé après authentification'
    );

    /*
    |--------------------------------------------------------------------------
    | Test 5 : deuxième session
    |--------------------------------------------------------------------------
    */

    $secondLogin = $service->login(
        $testUsername,
        $testPassword
    );

    check(
        $secondLogin['token'] !== $login['token'],
        'Deux sessions possèdent des jetons différents'
    );

    /*
    |--------------------------------------------------------------------------
    | Test 6 : déconnexion de la première session
    |--------------------------------------------------------------------------
    */

    $_SERVER['HTTP_AUTHORIZATION'] =
        'Bearer ' . $login['token'];

    $service->logout();

    check(
        $service->authenticate() === null,
        'Première session révoquée'
    );

    /*
    |--------------------------------------------------------------------------
    | Test 7 : deuxième session toujours active
    |--------------------------------------------------------------------------
    */

    $_SERVER['HTTP_AUTHORIZATION'] =
        'Bearer ' . $secondLogin['token'];

    check(
        $service->authenticate() !== null,
        'Deuxième session toujours active après déconnexion'
    );

    /*
    |--------------------------------------------------------------------------
    | Test 8 : compte désactivé
    |--------------------------------------------------------------------------
    */

    $deactivateStmt = $pdo->prepare(
        "UPDATE workers
         SET is_active = 0
         WHERE id = :id"
    );

    $deactivateStmt->execute([
        'id' => $workerId,
    ]);

    check(
        $service->authenticate() === null,
        'Un employé désactivé ne peut plus utiliser sa session'
    );

    /*
    |--------------------------------------------------------------------------
    | Résultat
    |--------------------------------------------------------------------------
    */

    echo PHP_EOL;
    echo "SUCCESS - {$assertions} vérifications réussies." . PHP_EOL;

} catch (Throwable $exception) {

    $exitCode = 1;

    echo PHP_EOL;
    echo "ERREUR - " . $exception->getMessage() . PHP_EOL;

} finally {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if ($previousAuthorization === null) {
        unset($_SERVER['HTTP_AUTHORIZATION']);
    } else {
        $_SERVER['HTTP_AUTHORIZATION'] = $previousAuthorization;
    }

    echo "Les données de test ont été annulées." . PHP_EOL;
}

exit($exitCode);

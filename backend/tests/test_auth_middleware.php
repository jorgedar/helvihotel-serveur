<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - TEST AUTH MIDDLEWARE
|--------------------------------------------------------------------------
| Vérifie le fonctionnement du middleware d'authentification :
| jeton valide, absent, invalide et révoqué.
| Les réponses d'erreur sont testées dans des processus PHP séparés,
| car Response::error() interrompt immédiatement l'exécution.
| Les données temporaires sont supprimées à la fin des tests.
*/

require_once dirname(__DIR__) . '/init.php';

use App\Core\Database;
use App\Services\AuthService;

$pdo = Database::getConnection();

$testUsername = 'test_middleware_' . bin2hex(random_bytes(5));
$testPassword = 'TestPassword_' . bin2hex(random_bytes(5));

$userId = null;
$workerId = null;
$childFile = null;

$assertions = 0;

/**
 * Vérifie une condition et affiche le résultat du test.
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
 * Exécute le middleware dans un processus PHP indépendant.
 *
 * Cela permet de tester les réponses Response::error()
 * sans interrompre le processus principal des tests.
 */
function runMiddlewareProcess(
    string $childFile,
    string $token
): string {
    $command = [
        PHP_BINARY,
        $childFile,
        $token,
    ];

    $process = proc_open(
        $command,
        [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ],
        $pipes
    );

    if (!is_resource($process)) {
        throw new RuntimeException(
            'Impossible de démarrer le processus PHP de test.'
        );
    }

    fclose($pipes[0]);

    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);

    fclose($pipes[1]);
    fclose($pipes[2]);

    $exitCode = proc_close($process);

    if ($exitCode !== 0 && trim($output) === '') {
        throw new RuntimeException(
            'Erreur du processus PHP : ' . $errors
        );
    }

    return trim($output);
}

try {
    /*
    |--------------------------------------------------------------------------
    | Création du fichier temporaire exécuté par les processus enfants
    |--------------------------------------------------------------------------
    */

    $childFile = sys_get_temp_dir()
        . DIRECTORY_SEPARATOR
        . 'helvihotel_auth_middleware_'
        . bin2hex(random_bytes(5))
        . '.php';

    $childContent = <<<'PHP'
<?php
declare(strict_types=1);

require_once $argv[0] === '' ? '' : getenv('HELVIHOTEL_INIT');

use App\Middleware\AuthMiddleware;

$token = $argv[1] ?? '';

if ($token !== '') {
    $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
}

$user = AuthMiddleware::requireAuthenticated();

echo json_encode([
    'success' => true,
    'user_id' => $user['user_id'],
]);
PHP;

    // Le chemin du fichier init.php est transmis au processus enfant.
    $childContent = str_replace(
        "require_once \$argv[0] === '' ? '' : getenv('HELVIHOTEL_INIT');",
        "require_once getenv('HELVIHOTEL_INIT');",
        $childContent
    );

    if (file_put_contents($childFile, $childContent) === false) {
        throw new RuntimeException(
            'Impossible de créer le fichier temporaire de test.'
        );
    }

    putenv(
        'HELVIHOTEL_INIT=' . dirname(__DIR__) . '/init.php'
    );

    /*
    |--------------------------------------------------------------------------
    | Récupération des références nécessaires
    |--------------------------------------------------------------------------
    */

    $companyId = (int) $pdo->query(
        "SELECT id FROM companies ORDER BY id LIMIT 1"
    )->fetchColumn();

    check($companyId > 0, 'Entreprise de test disponible');

    $hotelStmt = $pdo->prepare(
        "SELECT id FROM hotels
         WHERE company_id = :company_id
         LIMIT 1"
    );

    $hotelStmt->execute([
        'company_id' => $companyId,
    ]);

    $hotelId = (int) $hotelStmt->fetchColumn();

    check($hotelId > 0, 'Hôtel de test disponible');

    $roleId = (int) $pdo->query(
        "SELECT id FROM typesworker ORDER BY id LIMIT 1"
    )->fetchColumn();

    check($roleId > 0, 'Type d employé disponible');

    /*
    |--------------------------------------------------------------------------
    | Création de l'utilisateur et de l'employé temporaires
    |--------------------------------------------------------------------------
    */

    $pdo->beginTransaction();

    $userStmt = $pdo->prepare(
        "INSERT INTO users (username, password)
         VALUES (:username, :password)"
    );

    $userStmt->execute([
        'username' => $testUsername,
        'password' => password_hash(
            $testPassword,
            PASSWORD_DEFAULT
        ),
    ]);

    $userId = (int) $pdo->lastInsertId();

    $workerStmt = $pdo->prepare(
        "INSERT INTO workers (
            lastname,
            firstname,
            phone,
            email,
            is_active,
            user_id,
            type_worker_id,
            hotel_id
        ) VALUES (
            'Test',
            'Middleware',
            '000000000',
            :email,
            1,
            :user_id,
            :type_worker_id,
            :hotel_id
        )"
    );

    $workerStmt->execute([
        'email' => $testUsername . '@example.test',
        'user_id' => $userId,
        'type_worker_id' => $roleId,
        'hotel_id' => $hotelId,
    ]);

    $workerId = (int) $pdo->lastInsertId();

    /*
     * Les données doivent être visibles depuis les processus enfants.
     */
    $pdo->commit();

    /*
    |--------------------------------------------------------------------------
    | Création d'une session temporaire
    |--------------------------------------------------------------------------
    */

    $authService = new AuthService();

    $login = $authService->login(
        $testUsername,
        $testPassword
    );

    $token = $login['token'];

    check(
        $login['user']['user_id'] === $userId,
        'Session temporaire créée'
    );

    /*
    |--------------------------------------------------------------------------
    | Test 1 : jeton valide
    |--------------------------------------------------------------------------
    */

    $output = runMiddlewareProcess(
        $childFile,
        $token
    );

    $result = json_decode($output, true);

    check(
        is_array($result)
        && ($result['success'] ?? false) === true
        && ($result['user_id'] ?? null) === $userId,
        'Jeton valide accepté et utilisateur retourné'
    );

    /*
    |--------------------------------------------------------------------------
    | Test 2 : jeton absent
    |--------------------------------------------------------------------------
    */

    $output = runMiddlewareProcess(
        $childFile,
        ''
    );

    $result = json_decode($output, true);

    check(
        is_array($result)
        && ($result['success'] ?? true) === false,
        'Jeton absent refusé'
    );

    /*
    |--------------------------------------------------------------------------
    | Test 3 : jeton invalide
    |--------------------------------------------------------------------------
    */

    $output = runMiddlewareProcess(
        $childFile,
        'jeton_invalide_test'
    );

    $result = json_decode($output, true);

    check(
        is_array($result)
        && ($result['success'] ?? true) === false,
        'Jeton invalide refusé'
    );

    /*
    |--------------------------------------------------------------------------
    | Test 4 : jeton révoqué
    |--------------------------------------------------------------------------
    */

    $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;

    $authService->logout();

    unset($_SERVER['HTTP_AUTHORIZATION']);

    $output = runMiddlewareProcess(
        $childFile,
        $token
    );

    $result = json_decode($output, true);

    check(
        is_array($result)
        && ($result['success'] ?? true) === false,
        'Jeton révoqué refusé'
    );

    /*
    |--------------------------------------------------------------------------
    | Résultat
    |--------------------------------------------------------------------------
    */

    echo PHP_EOL;
    echo "SUCCESS - {$assertions} vérifications réussies." . PHP_EOL;

} catch (Throwable $exception) {

    echo PHP_EOL;
    echo "ERREUR - " . $exception->getMessage() . PHP_EOL;

} finally {

    // Nettoyage des données temporaires.
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if ($userId !== null) {
        $deleteSessions = $pdo->prepare(
            "DELETE FROM user_sessions WHERE user_id = :user_id"
        );

        $deleteSessions->execute([
            'user_id' => $userId,
        ]);

        if ($workerId !== null) {
            $deleteWorker = $pdo->prepare(
                "DELETE FROM workers WHERE id = :worker_id"
            );

            $deleteWorker->execute([
                'worker_id' => $workerId,
            ]);
        }

        $deleteUser = $pdo->prepare(
            "DELETE FROM users WHERE id = :user_id"
        );

        $deleteUser->execute([
            'user_id' => $userId,
        ]);
    }

    if ($childFile !== null && file_exists($childFile)) {
        unlink($childFile);
    }

    putenv('HELVIHOTEL_INIT');

    unset($_SERVER['HTTP_AUTHORIZATION']);

    echo "Nettoyage des données temporaires terminé." . PHP_EOL;
}

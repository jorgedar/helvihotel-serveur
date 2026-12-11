<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - TEST AUTHORIZATION MIDDLEWARE
|--------------------------------------------------------------------------
| Vérifie les restrictions d'accès aux hôtels et aux entreprises selon
| le rôle de l'employé.
|
| Les tests utilisent les entreprises et hôtels déjà présents en base.
| Aucune donnée métier n'est créée, modifiée ou supprimée.
|
| Les utilisateurs de test sont fictifs et construits directement
| dans ce fichier, sans créer de sessions ni d'employés.
|
| Exécution :
| php backend/tests/test_authorization_middleware.php
*/

require_once dirname(__DIR__) . '/init.php';

use App\Core\Authorization;
use App\Core\Database;
use App\Middleware\AuthorizationMiddleware;

/**
 * Affiche le résultat d'une assertion et met à jour les compteurs.
 */
function check(bool $condition, string $description): void
{
    global $passed, $total;

    $total++;

    if ($condition) {
        $passed++;
        echo "[OK] " . $description . PHP_EOL;
    } else {
        echo "[ECHEC] " . $description . PHP_EOL;
    }
}

/**
 * Exécute un contrôle d'accès dans un processus PHP séparé.
 *
 * Cela permet de tester les refus, car Response::error() termine
 * l'exécution du script.
 *
 * Les informations utilisateur sont transmises par un fichier JSON
 * temporaire pour éviter les problèmes de guillemets sous Windows.
 */
function runMiddlewareProcess(
    string $childFile,
    string $initFile,
    string $method,
    array $user,
    int $resourceId
): string {
    $userFile = tempnam(sys_get_temp_dir(), 'helvihotel_user_');

    if ($userFile === false) {
        throw new RuntimeException(
            'Impossible de créer le fichier utilisateur temporaire.'
        );
    }

    try {
        $json = json_encode($user, JSON_THROW_ON_ERROR);

        if (file_put_contents($userFile, $json) === false) {
            throw new RuntimeException(
                'Impossible d\'écrire le fichier utilisateur temporaire.'
            );
        }

        $command =
            escapeshellarg(PHP_BINARY) . ' ' .
            escapeshellarg($childFile) . ' ' .
            escapeshellarg($initFile) . ' ' .
            escapeshellarg($method) . ' ' .
            escapeshellarg($userFile) . ' ' .
            escapeshellarg((string) $resourceId);

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = proc_open($command, $descriptors, $pipes);

        if (!is_resource($process)) {
            throw new RuntimeException(
                'Impossible de démarrer le processus PHP de test.'
            );
        }

        fclose($pipes[0]);

        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);

        fclose($pipes[1]);
        fclose($pipes[2]);

        proc_close($process);

        return (string) $stdout . (string) $stderr;
    } finally {
        if (is_file($userFile)) {
            unlink($userFile);
        }
    }
}

/**
 * Vérifie qu'un accès est refusé avec le message attendu.
 *
 * Le contrôle est exécuté dans un processus séparé afin de ne pas
 * interrompre le fichier principal de test.
 */
function checkDenied(
    string $childFile,
    string $initFile,
    string $method,
    array $user,
    int $resourceId,
    string $description
): void {
    try {
        $output = runMiddlewareProcess(
            $childFile,
            $initFile,
            $method,
            $user,
            $resourceId
        );

        $denied = str_contains(
            $output,
            'Vous ne disposez pas des autorisations nécessaires.'
        );

        check($denied, $description);

        if (!$denied) {
            echo "      Sortie du processus enfant :" . PHP_EOL;
            echo "      " . trim($output) . PHP_EOL;
        }
    } catch (Throwable $e) {
        check(false, $description . ' - ' . $e->getMessage());
    }
}

// ---------------------------------------------------------------------
// Initialisation
// ---------------------------------------------------------------------

$passed = 0;
$total = 0;

echo PHP_EOL;
echo "============================================" . PHP_EOL;
echo " TEST AUTHORIZATION MIDDLEWARE" . PHP_EOL;
echo "============================================" . PHP_EOL;

$pdo = Database::getConnection();

// Récupération des hôtels existants et de leur entreprise.
$stmt = $pdo->query(
    "SELECT id AS hotel_id, company_id
     FROM hotels
     WHERE company_id IS NOT NULL
     ORDER BY id"
);

$hotels = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (count($hotels) === 0) {
    echo "[ERREUR] Aucun hôtel avec une entreprise associée." . PHP_EOL;
    exit(1);
}

// Hôtel de référence.
$mainHotel = $hotels[0];

$mainHotelId = (int) $mainHotel['hotel_id'];
$mainCompanyId = (int) $mainHotel['company_id'];

// Recherche d'un autre hôtel de la même entreprise.
$sameCompanyHotel = null;

// Recherche d'un hôtel appartenant à une autre entreprise.
$otherCompanyHotel = null;

foreach ($hotels as $hotel) {
    $hotelCompanyId = (int) $hotel['company_id'];

    if (
        $sameCompanyHotel === null &&
        $hotelCompanyId === $mainCompanyId &&
        (int) $hotel['hotel_id'] !== $mainHotelId
    ) {
        $sameCompanyHotel = $hotel;
    }

    if (
        $otherCompanyHotel === null &&
        $hotelCompanyId !== $mainCompanyId
    ) {
        $otherCompanyHotel = $hotel;
    }
}

// Utilisateurs fictifs construits à partir du contexte d'authentification.
$admin = [
    'type_worker_id' => Authorization::ROLE_ADMIN,
    'hotel_id' => $mainHotelId,
    'company_id' => $mainCompanyId,
];

// Admin sans hôtel de rattachement.
$adminWithoutHotel = [
    'type_worker_id' => Authorization::ROLE_ADMIN,
    'hotel_id' => null,
    'company_id' => $mainCompanyId,
];

$gouvernante = [
    'type_worker_id' => Authorization::ROLE_GOUVERNANTE,
    'hotel_id' => $mainHotelId,
    'company_id' => $mainCompanyId,
];

$femmeChambre = [
    'type_worker_id' => Authorization::ROLE_FEMME_CHAMBRE,
    'hotel_id' => $mainHotelId,
    'company_id' => $mainCompanyId,
];

$technicien = [
    'type_worker_id' => Authorization::ROLE_TECHNICIEN,
    'hotel_id' => $mainHotelId,
    'company_id' => $mainCompanyId,
];

// Le processus enfant permet de tester les refus sans interrompre ce fichier.
$childFile = tempnam(sys_get_temp_dir(), 'helvihotel_auth_test_');

if ($childFile === false) {
    echo "[ERREUR] Impossible de créer le fichier temporaire." . PHP_EOL;
    exit(1);
}

$childCode = <<<'PHP'
<?php
declare(strict_types=1);

require_once $argv[1];

use App\Middleware\AuthorizationMiddleware;

$method = $argv[2];

$userJson = file_get_contents($argv[3]);

if ($userJson === false) {
    throw new RuntimeException(
        'Impossible de lire le fichier utilisateur temporaire.'
    );
}

$user = json_decode(
    $userJson,
    true,
    512,
    JSON_THROW_ON_ERROR
);

$resourceId = (int) $argv[4];

if ($method === 'hotel') {
    AuthorizationMiddleware::requireHotelAccess($user, $resourceId);
} elseif ($method === 'company') {
    AuthorizationMiddleware::requireCompanyAccess($user, $resourceId);
} else {
    throw new RuntimeException('Méthode de test inconnue.');
}

echo 'ACCESS_GRANTED';
PHP;

if (file_put_contents($childFile, $childCode) === false) {
    unlink($childFile);
    echo "[ERREUR] Impossible d'écrire le fichier temporaire." . PHP_EOL;
    exit(1);
}

$initFile = dirname(__DIR__) . '/init.php';

try {
    echo PHP_EOL . "--- Accès hôtel ---" . PHP_EOL;

    // Admin avec hôtel : accès à un hôtel de son entreprise.
    try {
        AuthorizationMiddleware::requireHotelAccess(
            $admin,
            $mainHotelId
        );

        check(true, 'Admin avec hôtel : accès à son entreprise');
    } catch (Throwable $e) {
        check(false, 'Admin avec hôtel : accès à son entreprise');
    }

    // Admin sans hôtel : accès à un hôtel de son entreprise.
    try {
        AuthorizationMiddleware::requireHotelAccess(
            $adminWithoutHotel,
            $mainHotelId
        );

        check(
            true,
            'Admin sans hôtel : accès à un hôtel de son entreprise'
        );
    } catch (Throwable $e) {
        check(
            false,
            'Admin sans hôtel : accès à un hôtel de son entreprise'
        );
    }

    // Admin sans hôtel : accès à un autre hôtel de son entreprise.
    if ($sameCompanyHotel !== null) {
        $sameCompanyHotelId = (int) $sameCompanyHotel['hotel_id'];

        try {
            AuthorizationMiddleware::requireHotelAccess(
                $adminWithoutHotel,
                $sameCompanyHotelId
            );

            check(
                true,
                'Admin sans hôtel : accès à un autre hôtel de son entreprise'
            );
        } catch (Throwable $e) {
            check(
                false,
                'Admin sans hôtel : accès à un autre hôtel de son entreprise'
            );
        }
    } else {
        echo "[IGNORÉ] Pas de second hôtel dans la même entreprise." . PHP_EOL;
    }

    // Gouvernante : accès à son propre hôtel.
    try {
        AuthorizationMiddleware::requireHotelAccess(
            $gouvernante,
            $mainHotelId
        );

        check(true, 'Gouvernante : accès à son propre hôtel');
    } catch (Throwable $e) {
        check(false, 'Gouvernante : accès à son propre hôtel');
    }

    // Femme de chambre : accès à son propre hôtel.
    try {
        AuthorizationMiddleware::requireHotelAccess(
            $femmeChambre,
            $mainHotelId
        );

        check(true, 'Femme de chambre : accès à son propre hôtel');
    } catch (Throwable $e) {
        check(false, 'Femme de chambre : accès à son propre hôtel');
    }

    // Technicien : accès à son propre hôtel.
    try {
        AuthorizationMiddleware::requireHotelAccess(
            $technicien,
            $mainHotelId
        );

        check(true, 'Technicien : accès à son propre hôtel');
    } catch (Throwable $e) {
        check(false, 'Technicien : accès à son propre hôtel');
    }

    // Gouvernante : refus d'accès à un autre hôtel.
    if ($sameCompanyHotel !== null) {
        $sameCompanyHotelId = (int) $sameCompanyHotel['hotel_id'];

        checkDenied(
            $childFile,
            $initFile,
            'hotel',
            $gouvernante,
            $sameCompanyHotelId,
            'Gouvernante : refus d’accès à un autre hôtel'
        );
    } else {
        echo "[IGNORÉ] Pas de second hôtel dans la même entreprise." . PHP_EOL;
    }

    // Admin : refus d'accès à un hôtel d'une autre entreprise.
    if ($otherCompanyHotel !== null) {
        $otherCompanyHotelId = (int) $otherCompanyHotel['hotel_id'];

        checkDenied(
            $childFile,
            $initFile,
            'hotel',
            $admin,
            $otherCompanyHotelId,
            'Admin : refus d’accès à une autre entreprise'
        );
    } else {
        echo "[IGNORÉ] Pas d’hôtel appartenant à une autre entreprise." . PHP_EOL;
    }

    echo PHP_EOL . "--- Accès entreprise ---" . PHP_EOL;

    // Admin avec hôtel : accès à sa propre entreprise.
    try {
        AuthorizationMiddleware::requireCompanyAccess(
            $admin,
            $mainCompanyId
        );

        check(true, 'Admin avec hôtel : accès à sa propre entreprise');
    } catch (Throwable $e) {
        check(false, 'Admin avec hôtel : accès à sa propre entreprise');
    }

    // Admin sans hôtel : accès à sa propre entreprise.
    try {
        AuthorizationMiddleware::requireCompanyAccess(
            $adminWithoutHotel,
            $mainCompanyId
        );

        check(
            true,
            'Admin sans hôtel : accès à sa propre entreprise'
        );
    } catch (Throwable $e) {
        check(
            false,
            'Admin sans hôtel : accès à sa propre entreprise'
        );
    }

    // Admin : refus d'accès aux données d'une autre entreprise.
    if ($otherCompanyHotel !== null) {
        $otherCompanyId = (int) $otherCompanyHotel['company_id'];

        checkDenied(
            $childFile,
            $initFile,
            'company',
            $adminWithoutHotel,
            $otherCompanyId,
            'Admin sans hôtel : refus d’accès à une autre entreprise'
        );
    } else {
        echo "[IGNORÉ] Pas de seconde entreprise pour le test." . PHP_EOL;
    }
} finally {
    if (is_file($childFile)) {
        unlink($childFile);
    }
}

// ---------------------------------------------------------------------
// Résultat
// ---------------------------------------------------------------------

echo PHP_EOL;
echo "============================================" . PHP_EOL;
echo " RÉSULTAT : {$passed}/{$total} tests réussis" . PHP_EOL;
echo "============================================" . PHP_EOL;

exit($passed === $total ? 0 : 1);

<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/init.php';

use App\Core\Database;

try {
    $pdo = Database::getConnection();

    $statement = $pdo->query(
        'SELECT VERSION() AS version, DATABASE() AS database_name'
    );

    $result = $statement->fetch();

    echo "CONNEXION MYSQL REUSSIE\n";
    echo "Version : {$result['version']}\n";
    echo "Base : {$result['database_name']}\n";
    echo "Autoloader : fonctionnel\n";

} catch (Throwable $exception) {
    echo "ECHEC DU TEST\n";
    echo "Type : " . get_class($exception) . "\n";
    echo "Message : " . $exception->getMessage() . "\n";

    exit(1);
}

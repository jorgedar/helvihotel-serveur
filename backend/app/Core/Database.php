<?php

/*
* Description: Cette classe sera le point d'accès unique à la base 
*   de données pour les repositories et les services qui en auront besoin.
*
*   Une seule connexion PDO réutilisée pendant l'exécution de la requête.
*   Les erreurs PDO sont levées sous forme d'exceptions.
*   Les requêtes préparées natives sont privilégiées.
*   Les résultats SQL sont récupérés sous forme de tableaux associatifs.
*   Les identifiants de connexion ne sont jamais affichés.
*   Le fichier de configuration est recherché automatiquement depuis le dossier backend.
*/

declare(strict_types=1);

namespace App\Core;

use PDO;
use RuntimeException;

final class Database
{
    private static ?PDO $connection = null;

    /**
     * Empêche l'instanciation directe.
     */
    private function __construct()
    {
    }

    /**
     * Retourne l'unique connexion PDO de l'application.
     */
    public static function getConnection(): PDO
    {
        if (self::$connection instanceof PDO) {
            return self::$connection;
        }

        $configPath = dirname(__DIR__, 2) . '/config/config_db.php';

        if (!is_file($configPath)) {
            throw new RuntimeException(
                'Database configuration file not found.'
            );
        }

        $config = require $configPath;

        if (!is_array($config)) {
            throw new RuntimeException(
                'Invalid database configuration.'
            );
        }

        $requiredKeys = [
            'host',
            'port',
            'database',
            'username',
            'password',
            'charset',
        ];

        foreach ($requiredKeys as $key) {
            if (!array_key_exists($key, $config)) {
                throw new RuntimeException(
                    "Missing database configuration: {$key}."
                );
            }
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $config['host'],
            (int) $config['port'],
            $config['database'],
            $config['charset']
        );

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_STRINGIFY_FETCHES  => false,
        ];

        self::$connection = new PDO(
            $dsn,
            $config['username'],
            $config['password'],
            $options
        );

        return self::$connection;
    }
}

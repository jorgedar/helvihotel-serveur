<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - APPLICATION INITIALIZATION
|--------------------------------------------------------------------------
| Chargement automatique des classes, configuration CORS et initialisation
| du gestionnaire centralisé des erreurs.
*/

// =====================================================
// CONFIGURATION CORS
// =====================================================

$allowedOrigins = [
    'http://localhost:4200',
    'http://localhost:8100'
];

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';

if (in_array($origin, $allowedOrigins, true)) {

    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');

    header(
        'Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS'
    );

    header(
        'Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With'
    );

    header('Access-Control-Max-Age: 86400');
}

// Réponse aux requêtes preflight du navigateur.
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// =====================================================
// AUTOLOAD
// =====================================================

spl_autoload_register(
    static function (string $class): void {

        $prefix = 'App\\';
        $baseDirectory = __DIR__ . '/app/';

        if (!str_starts_with($class, $prefix)) {
            return;
        }

        $relativeClass = substr($class, strlen($prefix));

        $file = $baseDirectory
            . str_replace('\\', DIRECTORY_SEPARATOR, $relativeClass)
            . '.php';

        if (is_file($file)) {
            require_once $file;
        }
    }
);

// =====================================================
// GESTION DES ERREURS
// =====================================================

\App\Core\ErrorHandler::register();

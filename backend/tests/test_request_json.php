<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/init.php';

use App\Core\Request;

// Simulation d'une requête JSON.
$_SERVER['CONTENT_TYPE'] = 'application/json';

// Remplacement temporaire de php://input impossible en CLI.
// Ce test sera réalisé via un véritable appel HTTP.
echo "Test JSON : préparation terminée.\n";
echo "La réception JSON sera testée via Apache.\n";

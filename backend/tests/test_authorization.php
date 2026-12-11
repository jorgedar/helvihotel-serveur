<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/init.php';

use App\Core\Authorization;

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - TEST AUTHORIZATION
|--------------------------------------------------------------------------
| Vérifie les contrôles de rôles et les autorisations des utilisateurs.
*/

echo "TEST AUTHORIZATION - HELVIHOTEL V2\n";
echo "-----------------------------------\n";

// Utilisateurs fictifs pour les tests.
$admin = ['type_worker_id' => 1];
$gouvernante = ['type_worker_id' => 2];
$femmeChambre = ['type_worker_id' => 3];
$technicien = ['type_worker_id' => 4];

// 1. Vérification individuelle des rôles.
echo "Reconnaissance Admin : "
    . (Authorization::hasRole($admin, Authorization::ROLE_ADMIN) ? 'OK' : 'ECHEC')
    . "\n";

echo "Reconnaissance Gouvernante : "
    . (Authorization::hasRole($gouvernante, Authorization::ROLE_GOUVERNANTE) ? 'OK' : 'ECHEC')
    . "\n";

echo "Reconnaissance Femme de chambre : "
    . (Authorization::hasRole($femmeChambre, Authorization::ROLE_FEMME_CHAMBRE) ? 'OK' : 'ECHEC')
    . "\n";

echo "Reconnaissance Technicien : "
    . (Authorization::hasRole($technicien, Authorization::ROLE_TECHNICIEN) ? 'OK' : 'ECHEC')
    . "\n";

// 2. Vérification de plusieurs rôles autorisés.
echo "Rôles autorisés : "
    . (Authorization::hasAnyRole(
        $gouvernante,
        [
            Authorization::ROLE_ADMIN,
            Authorization::ROLE_GOUVERNANTE
        ]
    ) ? 'OK' : 'ECHEC')
    . "\n";

// 3. Refus d'un rôle non autorisé.
echo "Refus d'un rôle incorrect : "
    . (!Authorization::hasRole($femmeChambre, Authorization::ROLE_ADMIN) ? 'OK' : 'ECHEC')
    . "\n";

// 4. Refus d'un utilisateur sans rôle.
echo "Refus d'un utilisateur sans rôle : "
    . (!Authorization::hasRole([], Authorization::ROLE_ADMIN) ? 'OK' : 'ECHEC')
    . "\n";

echo "-----------------------------------\n";
echo "Tests terminés.\n";

<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/init.php';

use App\Core\Auth;

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - TEST AUTH
|--------------------------------------------------------------------------
| Vérifie la génération, le hash et la vérification des jetons
| Bearer utilisés pour authentifier les utilisateurs de l'API.
*/

echo "TEST AUTH - HELVIHOTEL V2\n";
echo "--------------------------\n";

// 1. Génération d'un jeton.
$token = Auth::generateToken();

echo "Génération du jeton : "
    . (is_string($token) && strlen($token) > 0 ? 'OK' : 'ECHEC')
    . "\n";

// 2. Vérification de la longueur du hash.
$hash = Auth::hashToken($token);

echo "Hash SHA-256 : "
    . (strlen($hash) === 64 ? 'OK' : 'ECHEC')
    . "\n";

// 3. Vérification du jeton correct.
echo "Vérification du jeton correct : "
    . (Auth::verifyToken($token, $hash) ? 'OK' : 'ECHEC')
    . "\n";

// 4. Refus d'un jeton incorrect.
echo "Refus du jeton incorrect : "
    . (!Auth::verifyToken('faux_jeton', $hash) ? 'OK' : 'ECHEC')
    . "\n";

// 5. Refus d'un hash invalide.
echo "Refus du hash invalide : "
    . (!Auth::verifyToken($token, 'hash_invalide') ? 'OK' : 'ECHEC')
    . "\n";

// 6. Vérification de l'absence de jeton Bearer.
unset($_SERVER['HTTP_AUTHORIZATION']);

echo "Absence de jeton Bearer : "
    . (Auth::getBearerToken() === null ? 'OK' : 'ECHEC')
    . "\n";



// 7. Récupération d'un jeton Bearer valide.
$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;

echo "Récupération du jeton Bearer : "
    . (Auth::getBearerToken() === $token ? 'OK' : 'ECHEC')
    . "\n";

// 8. Refus d'un en-tête Authorization mal formé.
$_SERVER['HTTP_AUTHORIZATION'] = 'Basic faux_jeton';

echo "Refus d'un en-tête mal formé : "
    . (Auth::getBearerToken() === null ? 'OK' : 'ECHEC')
    . "\n";


    
echo "--------------------------\n";
echo "Tests terminés.\n";

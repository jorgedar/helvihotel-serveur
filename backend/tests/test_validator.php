<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/init.php';

use App\Core\Validator;

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - TEST VALIDATOR
|--------------------------------------------------------------------------
| Vérifie le fonctionnement des méthodes de validation des données
| utilisées par les futurs endpoints de l'API.
*/

echo "TEST VALIDATOR - HELVIHOTEL V2\n";
echo "-------------------------------\n";

// 1. Champs obligatoires
$errors = Validator::required(
    ['username' => 'admin', 'email' => ''],
    ['username', 'email']
);
echo "Champs obligatoires : "
    . (isset($errors['email']) ? 'OK' : 'ECHEC') . "\n";

// 2. Chaîne de caractères
$errors = Validator::string('HelviHotel', 'name', 50);
echo "Chaîne de caractères : "
    . (Validator::passes($errors) ? 'OK' : 'ECHEC') . "\n";

// 3. Entier positif
$errors = Validator::positiveInteger(12, 'hotel_id');
echo "Entier positif : "
    . (Validator::passes($errors) ? 'OK' : 'ECHEC') . "\n";

// 4. Valeur numérique
$errors = Validator::numeric('125.50', 'price');
echo "Valeur numérique : "
    . (Validator::passes($errors) ? 'OK' : 'ECHEC') . "\n";

// 5. Adresse e-mail
$errors = Validator::email('admin@example.com', 'email');
echo "Adresse e-mail : "
    . (Validator::passes($errors) ? 'OK' : 'ECHEC') . "\n";

// 6. Date valide
$errors = Validator::date('2026-11-15', 'start_date');
echo "Date valide : "
    . (Validator::passes($errors) ? 'OK' : 'ECHEC') . "\n";

// 7. Valeur autorisée
$errors = Validator::in(2, 'status', [1, 2, 3]);
echo "Valeur autorisée : "
    . (Validator::passes($errors) ? 'OK' : 'ECHEC') . "\n";



echo "\nTESTS DES DONNEES INVALIDES\n";

// Champ obligatoire manquant
$errors = Validator::required([], ['username']);
echo "Champ manquant : "
    . (isset($errors['username']) ? 'OK' : 'ECHEC') . "\n";

// Chaîne trop longue
$errors = Validator::string(str_repeat('A', 60), 'name', 50);
echo "Chaîne trop longue : "
    . (isset($errors['name']) ? 'OK' : 'ECHEC') . "\n";

// Identifiant invalide
$errors = Validator::positiveInteger(-5, 'hotel_id');
echo "Identifiant négatif : "
    . (isset($errors['hotel_id']) ? 'OK' : 'ECHEC') . "\n";

// E-mail invalide
$errors = Validator::email('adresse-invalide', 'email');
echo "E-mail invalide : "
    . (isset($errors['email']) ? 'OK' : 'ECHEC') . "\n";

// Date inexistante
$errors = Validator::date('2026-02-30', 'start_date');
echo "Date inexistante : "
    . (isset($errors['start_date']) ? 'OK' : 'ECHEC') . "\n";

// Valeur non autorisée
$errors = Validator::in(9, 'status', [1, 2, 3]);
echo "Valeur non autorisée : "
    . (isset($errors['status']) ? 'OK' : 'ECHEC') . "\n";




echo "-------------------------------\n";
echo "Tests terminés.\n";

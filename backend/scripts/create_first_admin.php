<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - FIRST ADMIN PROVISIONING
|--------------------------------------------------------------------------
| Crée le premier compte Admin d'une entreprise lors de son provisionnement
| par Helvitech. Ce script est exclusivement destiné à une exécution CLI.
*/

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Accès interdit.\n");
}

require_once dirname(__DIR__) . '/init.php';

use App\Core\Database;

// Vérifie les paramètres fournis en ligne de commande.
if ($argc !== 7) {
    exit(
        "Utilisation : php create_first_admin.php "
        . "<company_id> <username> <lastname> <firstname> <phone> <email>\n"
    );
}

$companyId = filter_var($argv[1], FILTER_VALIDATE_INT);
$username  = trim($argv[2]);
$lastname  = trim($argv[3]);
$firstname = trim($argv[4]);
$phone     = trim($argv[5]);
$email     = trim($argv[6]);

$password = getenv('HELVIHOTEL_ADMIN_PASSWORD');

if ($companyId === false || $companyId <= 0) {
    exit("Identifiant entreprise invalide.\n");
}

if (
    $username === '' ||
    mb_strlen($username) > 100 ||
    $lastname === '' ||
    $firstname === '' ||
    $phone === '' ||
    $email === ''
) {
    exit("Tous les champs sont obligatoires et le username ne doit pas dépasser 100 caractères.\n");
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    exit("Adresse email invalide.\n");
}

if ($password === false || $password === '') {
    exit("Le mot de passe est obligatoire.\n");
}

try {
    $pdo = Database::getConnection();

    $pdo->beginTransaction();

    // Vérifie que l'entreprise existe et qu'elle est active.
    $stmt = $pdo->prepare(
        'SELECT id
         FROM companies
         WHERE id = :company_id
           AND is_active = 1
         FOR UPDATE'
    );

    $stmt->execute([
        'company_id' => $companyId,
    ]);

    if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
        throw new RuntimeException(
            'Entreprise introuvable ou inactive.'
        );
    }

    // Vérifie que le rôle Admin existe.
    $stmt = $pdo->prepare(
        'SELECT id
         FROM typesworker
         WHERE id = 1'
    );

    $stmt->execute();

    if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
        throw new RuntimeException(
            'Le rôle Admin (type_worker_id = 1) est introuvable.'
        );
    }

    // Empêche la création d'un deuxième Admin initial pour l'entreprise.
    $stmt = $pdo->prepare(
        'SELECT id
         FROM workers
         WHERE company_id = :company_id
           AND type_worker_id = 1
         LIMIT 1'
    );

    $stmt->execute([
        'company_id' => $companyId,
    ]);

    if ($stmt->fetch(PDO::FETCH_ASSOC)) {
        throw new RuntimeException(
            'Cette entreprise possède déjà un Admin.'
        );
    }

    // Crée le compte utilisateur avec un mot de passe haché.
    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

    if ($passwordHash === false) {
        throw new RuntimeException(
            'Impossible de sécuriser le mot de passe.'
        );
    }

    $stmt = $pdo->prepare(
        'INSERT INTO users (username, password)
         VALUES (:username, :password)'
    );

    $stmt->execute([
        'username' => $username,
        'password' => $passwordHash,
    ]);

    $userId = (int) $pdo->lastInsertId();

    // Crée l'employé Admin sans affectation à un hôtel.
    $stmt = $pdo->prepare(
        'INSERT INTO workers (
            lastname,
            firstname,
            phone,
            email,
            user_id,
            type_worker_id,
            company_id,
            hotel_id
        ) VALUES (
            :lastname,
            :firstname,
            :phone,
            :email,
            :user_id,
            1,
            :company_id,
            NULL
        )'
    );

    $stmt->execute([
        'lastname'  => $lastname,
        'firstname' => $firstname,
        'phone'     => $phone,
        'email'     => $email,
        'user_id'   => $userId,
        'company_id'=> $companyId,
    ]);

    $workerId = (int) $pdo->lastInsertId();

    $pdo->commit();

    echo "Premier Admin créé avec succès.\n";
    echo "Entreprise ID : {$companyId}\n";
    echo "Utilisateur ID : {$userId}\n";
    echo "Employé ID : {$workerId}\n";
    echo "Username : {$username}\n";
    echo "Hôtel : aucun (hotel_id = NULL)\n";

} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    fwrite(
        STDERR,
        "Erreur : " . $e->getMessage() . "\n"
    );

    exit(1);

} finally {
    unset($password);
    putenv('HELVIHOTEL_ADMIN_PASSWORD');
}
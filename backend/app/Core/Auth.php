<?php

declare(strict_types=1);

namespace App\Core;

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - AUTH
|--------------------------------------------------------------------------
| Centralise les opérations fondamentales d'authentification par jeton.
| Génère les jetons Bearer, calcule leur hash et récupère les jetons
| transmis dans les requêtes HTTP.
*/

final class Auth
{
    /**
     * Génère un jeton aléatoire sécurisé.
     *
     * Le jeton original sera transmis au frontend une seule fois.
     * Seul son hash devra être conservé en base de données.
     */
    public static function generateToken(): string
    {
        return rtrim(
            strtr(
                base64_encode(random_bytes(32)),
                '+/',
                '-_'
            ),
            '='
        );
    }

    /**
     * Calcule le hash SHA-256 d'un jeton.
     *
     * Le hash est destiné au stockage en base de données.
     */
    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Récupère le jeton Bearer transmis dans la requête HTTP.
     *
     * Retourne null si aucun jeton valide n'est présent.
     */
    public static function getBearerToken(): ?string
    {
        $authorization = Request::getHeader('Authorization');

        if ($authorization === null) {
            return null;
        }

        if (!preg_match(
            '/^Bearer\s+([A-Za-z0-9_-]+)$/i',
            trim($authorization),
            $matches
        )) {
            return null;
        }

        return $matches[1];
    }

    /**
     * Compare un jeton reçu avec son hash enregistré.
     */
    public static function verifyToken(
        string $token,
        string $storedHash
    ): bool {
        if (
            $token === ''
            || !preg_match('/^[a-f0-9]{64}$/i', $storedHash)
        ) {
            return false;
        }

        return hash_equals(
            $storedHash,
            self::hashToken($token)
        );
    }
}

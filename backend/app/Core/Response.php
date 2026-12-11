<?php

declare(strict_types=1);

namespace App\Core;

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - HTTP RESPONSE
|--------------------------------------------------------------------------
|
| CODES HTTP UTILISES DANS L'API
|
| 200 - OK
|       La requête a été traitée avec succès.
|
| 201 - CREATED
|       Une nouvelle ressource a été créée.
|
| 204 - NO CONTENT
|       La requête a réussi. Aucun contenu n'est retourné.
|
| 400 - BAD REQUEST
|       La requête est invalide ou mal formée.
|
| 401 - UNAUTHORIZED
|       Authentification absente, invalide ou expirée.
|
| 403 - FORBIDDEN
|       L'utilisateur est authentifié, mais ne possède pas
|       les autorisations nécessaires.
|
| 404 - NOT FOUND
|       La ressource demandée n'existe pas.
|
| 405 - METHOD NOT ALLOWED
|       La méthode HTTP utilisée n'est pas autorisée.
|
| 409 - CONFLICT
|       Conflit avec l'état actuel de la ressource.
|
| 415 - UNSUPPORTED MEDIA TYPE
|       Le format de contenu envoyé n'est pas accepté.
|
| 422 - UNPROCESSABLE CONTENT
|       La requête est comprise, mais les données ne respectent
|       pas les règles de validation.
|
| 429 - TOO MANY REQUESTS
|       Trop de requêtes ont été envoyées dans un délai donné.
|
| 500 - INTERNAL SERVER ERROR
|       Une erreur interne inattendue est survenue.
|
| 503 - SERVICE UNAVAILABLE
|       Le service est temporairement indisponible.
|
|--------------------------------------------------------------------------
*/

final class Response
{
    /**
     * Retourne une réponse JSON.
     */
    public static function json(
        bool $success,
        string $message,
        mixed $data = null,
        int $statusCode = 200
    ): never {
        http_response_code($statusCode);

        header('Content-Type: application/json; charset=utf-8');

        echo json_encode(
            [
                'success' => $success,
                'message' => $message,
                'data' => $data,
            ],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );

        exit;
    }

    /**
     * Retourne une réponse de succès.
     */
    public static function success(
        string $message = 'Opération effectuée.',
        mixed $data = null,
        int $statusCode = 200
    ): never {
        self::json(
            true,
            $message,
            $data,
            $statusCode
        );
    }

    /**
     * Retourne une réponse d'erreur.
     */
    public static function error(
        string $message = 'Une erreur est survenue.',
        int $statusCode = 400,
        mixed $data = null
    ): never {
        self::json(
            false,
            $message,
            $data,
            $statusCode
        );
    }

    /**
     * Retourne une réponse HTTP 204 sans contenu.
     */
    public static function noContent(): never
    {
        http_response_code(204);
        exit;
    }
}

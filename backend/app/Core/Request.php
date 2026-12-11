<?php

declare(strict_types=1);

namespace App\Core;

use JsonException;

/**
 * HELVIHOTEL V2
 *
 * Gestion des requêtes HTTP entrantes.
 *
 * Méthodes :
 * - getMethod()   : récupère la méthode HTTP.
 * - getHeader()   : récupère un en-tête HTTP.
 * - getQueryParam(): récupère un paramètre de l'URL.
 * - getJsonBody() : récupère et valide un corps JSON.
 */
final class Request
{
    /**
     * Récupère la méthode HTTP utilisée.
     *
     * Exemples : GET, POST, PUT, DELETE.
     */
    public static function getMethod(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    }

    /**
     * Récupère un en-tête HTTP.
     */
    public static function getHeader(string $name): ?string
    {
        $normalizedName = strtoupper(str_replace('-', '_', $name));

        // En-têtes HTTP classiques.
        $serverKey = 'HTTP_' . $normalizedName;

        // Certains en-têtes utilisent une clé particulière.
        if ($normalizedName === 'CONTENT_TYPE') {
            $serverKey = 'CONTENT_TYPE';
        } elseif ($normalizedName === 'CONTENT_LENGTH') {
            $serverKey = 'CONTENT_LENGTH';
        } elseif ($normalizedName === 'AUTHORIZATION') {
            $serverKey = 'HTTP_AUTHORIZATION';

            if (!isset($_SERVER[$serverKey])) {
                $serverKey = 'REDIRECT_HTTP_AUTHORIZATION';
            }
        }

        if (isset($_SERVER[$serverKey])) {
            return trim((string) $_SERVER[$serverKey]);
        }

        // Compatibilité avec les serveurs fournissant getallheaders().
        if (function_exists('getallheaders')) {
            foreach (getallheaders() as $headerName => $value) {
                if (strcasecmp($headerName, $name) === 0) {
                    return trim((string) $value);
                }
            }
        }

        return null;
    }

    /**
     * Récupère un paramètre transmis dans l'URL.
     *
     * Exemple : ?page=2
     */
    public static function getQueryParam(string $name): ?string
    {
        if (!isset($_GET[$name]) || !is_scalar($_GET[$name])) {
            return null;
        }

        return trim((string) $_GET[$name]);
    }

    /**
     * Récupère et valide le corps JSON de la requête.
     *
     * Le contenu doit :
     * - utiliser le Content-Type application/json ;
     * - contenir un JSON valide ;
     * - être un objet JSON.
     *
     * Retourne les données sous forme de tableau associatif.
     */
    public static function getJsonBody(): array
    {
        $contentType = self::getHeader('Content-Type');

        if (
            $contentType === null
            || !preg_match(
                '/^application\/json(?:\s*;|$)/i',
                $contentType
            )
        ) {
            Response::error(
                'Le format de la requête doit être JSON.',
                415
            );
        }

        $rawBody = file_get_contents('php://input');

        if ($rawBody === false || trim($rawBody) === '') {
            Response::error(
                'Le corps de la requête est vide.',
                400
            );
        }

        try {
            $decoded = json_decode(
                $rawBody,
                false,
                512,
                JSON_THROW_ON_ERROR
            );
        } catch (JsonException) {
            Response::error(
                'Le format JSON de la requête est invalide.',
                400
            );
        }

        if (!$decoded instanceof \stdClass) {
            Response::error(
                'Le contenu JSON doit être un objet.',
                400
            );
        }

        return get_object_vars($decoded);
    }
}

<?php

declare(strict_types=1);

namespace App\Core;

use ErrorException;
use Throwable;

final class ErrorHandler
{
    private static bool $registered = false;

    /**
     * Enregistre les gestionnaires d'erreurs de l'application.
     */
    public static function register(): void
    {
        if (self::$registered) {
            return;
        }

        self::$registered = true;

        // Désactive l'affichage des erreurs techniques.
        ini_set('display_errors', '0');
        ini_set('log_errors', '1');

        error_reporting(E_ALL);

        // Gestion des erreurs PHP.
        set_error_handler([self::class, 'handleError']);

        // Gestion des exceptions non interceptées.
        set_exception_handler([self::class, 'handleException']);

        // Gestion des erreurs fatales.
        register_shutdown_function([self::class, 'handleShutdown']);
    }

    /**
     * Convertit les erreurs PHP en exceptions.
     */
    public static function handleError(
        int $severity,
        string $message,
        string $file,
        int $line
    ): bool {
        // Respecte les erreurs volontairement masquées avec @.
        if (!(error_reporting() & $severity)) {
            return false;
        }

        throw new ErrorException(
            $message,
            0,
            $severity,
            $file,
            $line
        );
    }

    /**
     * Traite les exceptions non interceptées.
     */
    public static function handleException(
        Throwable $exception
    ): void {
        self::writeLog(
            'UNCAUGHT_EXCEPTION',
            get_class($exception) . ': ' . $exception->getMessage(),
            $exception->getFile(),
            $exception->getLine(),
            $exception->getTraceAsString()
        );

        if (!headers_sent()) {
            Response::error(
                'Une erreur interne est survenue.',
                500
            );
        }

        exit(1);
    }

    /**
     * Détecte les erreurs fatales à la fin de l'exécution.
     */
    public static function handleShutdown(): void
    {
        $error = error_get_last();

        if ($error === null) {
            return;
        }

        $fatalTypes = [
            E_ERROR,
            E_PARSE,
            E_CORE_ERROR,
            E_COMPILE_ERROR,
            E_USER_ERROR,
        ];

        if (!in_array($error['type'], $fatalTypes, true)) {
            return;
        }

        self::writeLog(
            'FATAL_ERROR',
            $error['message'],
            $error['file'],
            $error['line']
        );

        if (!headers_sent()) {
            Response::error(
                'Une erreur interne est survenue.',
                500
            );
        }
    }

    /**
     * Enregistre les détails techniques dans le fichier journal.
     */
    private static function writeLog(
        string $type,
        string $message,
        string $file,
        int $line,
        string $trace = ''
    ): void {
        $logDirectory = dirname(__DIR__, 2)
            . DIRECTORY_SEPARATOR
            . 'storage'
            . DIRECTORY_SEPARATOR
            . 'logs';

        $logFile = $logDirectory
            . DIRECTORY_SEPARATOR
            . 'app.log';

        try {
            if (!is_dir($logDirectory)) {
                if (!mkdir($logDirectory, 0775, true) && !is_dir($logDirectory)) {
                    return;
                }
            }

            $entry = sprintf(
                "[%s] %s: %s in %s:%d\n",
                date('Y-m-d H:i:s'),
                $type,
                $message,
                $file,
                $line
            );

            if ($trace !== '') {
                $entry .= "Stack trace:\n" . $trace . "\n";
            }

            $entry .= str_repeat('-', 80) . "\n";

            error_log($entry, 3, $logFile);

        } catch (Throwable) {
            // Une erreur de journalisation ne doit pas provoquer
            // une nouvelle erreur dans le gestionnaire.
        }
    }
}

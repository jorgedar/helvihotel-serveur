<?php

declare(strict_types=1);

namespace App\Core;

/*
|--------------------------------------------------------------------------
| HELVIHOTEL V2 - VALIDATOR
|--------------------------------------------------------------------------
| Centralise la validation des données reçues par l'API.
| Vérifie les champs obligatoires, les types et les formats afin de
| garantir la cohérence des données avant leur traitement.
*/

final class Validator
{
    /**
     * Vérifie que les champs indiqués sont présents et non vides.
     */
    public static function required(array $data, array $fields): array
    {
        $errors = [];

        foreach ($fields as $field) {
            if (
                !array_key_exists($field, $data)
                || $data[$field] === null
                || (is_string($data[$field]) && trim($data[$field]) === '')
            ) {
                $errors[$field] = 'Ce champ est obligatoire.';
            }
        }

        return $errors;
    }

    /**
     * Vérifie qu'une valeur est une chaîne de caractères.
     */
    public static function string(
        mixed $value,
        string $field,
        ?int $maxLength = null
    ): array {
        $errors = [];

        if (!is_string($value)) {
            return [$field => 'Ce champ doit être une chaîne de caractères.'];
        }

        if ($maxLength !== null && mb_strlen($value) > $maxLength) {
            $errors[$field] = sprintf(
                'Ce champ ne peut pas dépasser %d caractères.',
                $maxLength
            );
        }

        return $errors;
    }

    /**
     * Vérifie qu'une valeur est un entier positif.
     */
    public static function positiveInteger(
        mixed $value,
        string $field
    ): array {
        if (
            filter_var($value, FILTER_VALIDATE_INT) === false
            || (int) $value <= 0
        ) {
            return [$field => 'Ce champ doit être un entier positif.'];
        }

        return [];
    }

    /**
     * Vérifie qu'une valeur est un nombre.
     */
    public static function numeric(
        mixed $value,
        string $field
    ): array {
        if (!is_numeric($value)) {
            return [$field => 'Ce champ doit être numérique.'];
        }

        return [];
    }

    /**
     * Vérifie le format d'une adresse e-mail.
     */
    public static function email(
        mixed $value,
        string $field
    ): array {
        if (
            !is_string($value)
            || filter_var($value, FILTER_VALIDATE_EMAIL) === false
        ) {
            return [$field => 'Adresse e-mail invalide.'];
        }

        return [];
    }

    /**
     * Vérifie qu'une date respecte exactement le format YYYY-MM-DD.
     */
    public static function date(
        mixed $value,
        string $field
    ): array {
        if (!is_string($value)) {
            return [$field => 'La date doit être une chaîne de caractères.'];
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        $dateErrors = \DateTimeImmutable::getLastErrors();

        if (
            $date === false
            || ($dateErrors !== false && (
                $dateErrors['warning_count'] > 0
                || $dateErrors['error_count'] > 0
            ))
            || $date->format('Y-m-d') !== $value
        ) {
            return [$field => 'La date doit respecter le format YYYY-MM-DD.'];
        }

        return [];
    }

    /**
     * Vérifie qu'une valeur appartient à une liste autorisée.
     */
    public static function in(
        mixed $value,
        string $field,
        array $allowedValues
    ): array {
        if (!in_array($value, $allowedValues, true)) {
            return [$field => 'La valeur sélectionnée est invalide.'];
        }

        return [];
    }

    /**
     * Fusionne plusieurs résultats de validation.
     */
    public static function merge(array ...$validationResults): array
    {
        $errors = [];

        foreach ($validationResults as $result) {
            $errors = array_merge($errors, $result);
        }

        return $errors;
    }

    /**
     * Vérifie si aucune erreur n'a été détectée.
     */
    public static function passes(array $errors): bool
    {
        return $errors === [];
    }
}

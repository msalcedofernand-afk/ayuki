<?php

function isValidPhoneNumber(string $phone, bool $required = true): bool {
    $phone = trim($phone);
    if ($phone === '') return !$required;
    if (!preg_match('/^\+?[0-9(). -]+$/', $phone)) return false;
    $digits = preg_replace('/\D+/', '', $phone);
    return strlen($digits) >= 7 && strlen($digits) <= 15;
}

function requireIntegerInput($value, string $label, int $min, int $max): int {
    $raw = trim((string)$value);
    if (!preg_match('/^\d+$/', $raw)) throw new RuntimeException($label.' debe contener solo números enteros.');
    $number = filter_var($raw, FILTER_VALIDATE_INT);
    if ($number === false || $number < $min || $number > $max) throw new RuntimeException($label.' debe estar entre '.$min.' y '.$max.'.');
    return $number;
}

function requireDecimalInput($value, string $label, float $min, float $max): float {
    $raw = trim((string)$value);
    if (!preg_match('/^\d+(?:\.\d{1,2})?$/', $raw)) throw new RuntimeException($label.' debe ser un número válido con hasta dos decimales.');
    $number = (float)$raw;
    if ($number < $min || $number > $max) throw new RuntimeException($label.' está fuera del rango permitido.');
    return $number;
}

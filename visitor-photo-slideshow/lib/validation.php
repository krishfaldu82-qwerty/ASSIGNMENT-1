<?php
declare(strict_types=1);

// Pure functions (no database, no globals) so they are easy to unit-test.

const NAME_MAX_LENGTH = 40;
// No I, L, O, 0 or 1: they are easy to confuse when someone reads a code aloud or types it.
const CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
const CODE_LENGTH   = 6;

function normalize_name(string $name): string
{
    // Collapse any whitespace (including newlines and tabs) into single spaces.
    return trim((string)preg_replace('/\s+/u', ' ', $name));
}

function valid_name(string $name): bool
{
    $len = mb_strlen($name);
    if ($len < 1 || $len > NAME_MAX_LENGTH) {
        return false;
    }
    // Letters (any language), digits, space, dot, apostrophe, hyphen.
    return preg_match('/^[\p{L}\p{N} .\'’\-]+$/u', $name) === 1;
}

function generate_code(): string
{
    $code = '';
    $max  = strlen(CODE_ALPHABET) - 1;
    for ($i = 0; $i < CODE_LENGTH; $i++) {
        $code .= CODE_ALPHABET[random_int(0, $max)];
    }
    return $code;
}

function normalize_code(string $input): string
{
    return strtoupper((string)preg_replace('/[^A-Za-z0-9]/', '', $input));
}

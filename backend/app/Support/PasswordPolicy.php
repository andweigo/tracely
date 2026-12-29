<?php

namespace App\Support;

/** One password rule for the API and the admin portal. */
class PasswordPolicy
{
    /** @return string|null what is wrong with it, or null when it is fine */
    public static function problem(string $password): ?string
    {
        $length = strlen($password);
        if ($length === 0) {
            return 'Password is required.';
        }
        if ($length < 8) {
            return "Password is too short — use at least 8 characters (currently {$length}).";
        }
        if ($length > 32) {
            return "Password is too long — use at most 32 characters (currently {$length}).";
        }
        if (trim($password) !== $password) {
            return 'Password cannot start or end with spaces.';
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $password)) {
            return 'Password contains unsupported control characters.';
        }

        $missing = [];
        if (! preg_match('/[A-Z]/', $password)) {
            $missing[] = 'an uppercase letter (A–Z)';
        }
        if (! preg_match('/[a-z]/', $password)) {
            $missing[] = 'a lowercase letter (a–z)';
        }
        if (! preg_match('/[0-9]/', $password)) {
            $missing[] = 'a number (0–9)';
        }
        if (! preg_match('/[^A-Za-z0-9\s]/', $password)) {
            $missing[] = 'a symbol (e.g. !@#$%)';
        }
        if ($missing !== []) {
            $list = count($missing) === 1
                ? $missing[0]
                : implode(', ', array_slice($missing, 0, -1)).' and '.end($missing);

            return "Password must include {$list}.";
        }

        $lower = strtolower($password);
        foreach (['password', '123456', 'qwerty', 'admin123', 'letmein', 'tracely123'] as $weak) {
            if (str_contains($lower, $weak)) {
                return "Password cannot contain the commonly guessed phrase \"{$weak}\".";
            }
        }

        return null;
    }
}

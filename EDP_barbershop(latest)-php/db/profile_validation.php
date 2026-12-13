<?php
declare(strict_types=1);

function profile_password_error(string $current, string $password, string $confirmation): ?string
{
    if ($current === '') return 'Enter your current password.';
    if (str_contains($current, "\0") || str_contains($password, "\0")) return 'Passwords cannot contain null characters.';
    if (mb_strlen($password) < 8) return 'Use at least 8 characters.';
    if (strlen($password) > 72) return 'That password is too long. Please use a shorter one.';
    if (!preg_match('/[a-z]/', $password) || !preg_match('/[A-Z]/', $password) || !preg_match('/[0-9]/', $password)) {
        return 'Include an uppercase letter, a lowercase letter, and a number.';
    }
    if ($password !== $confirmation) return 'The new passwords do not match.';
    if ($current === $password) return 'Choose a password different from your current password.';
    return null;
}

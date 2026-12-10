<?php
/* =========================================================
   Password rules (used when creating or changing a password)
   - more than 8 characters (9 or more)
   - at least 1 capital letter
   - at least 1 number
   - letters and numbers only: no special characters, no spaces
   ========================================================= */

// Minimum password length
const PASSWORD_MIN_LENGTH = 9;
// Hint text shown to users under the password field
const PASSWORD_HINT = 'At least 9 characters with 1 capital letter and 1 number. Letters and numbers only: no spaces or special characters.';
// Pattern used by the HTML form to check the password in the browser
const PASSWORD_PATTERN = '(?=.*[A-Z])(?=.*[0-9])[A-Za-z0-9]{9,}';

// Checks a password against every rule. Returns an error message, or null if the password is fine.
// Returns an error message, or null when the password follows every rule
function password_rule_error(string $password): ?string
{
    // Rule 1: no spaces
    if (preg_match('/\s/', $password)) {
        return 'Password must not contain spaces.';
    }
    // Rule 2: no special characters (only letters and numbers)
    if (preg_match('/[^A-Za-z0-9]/', $password)) {
        return 'Password can only use letters and numbers. No special characters.';
    }
    // Rule 3: long enough
    if (strlen($password) < PASSWORD_MIN_LENGTH) {
        return 'Password must be at least ' . PASSWORD_MIN_LENGTH . ' characters.';
    }
    // Rule 4: at least one capital letter
    if (!preg_match('/[A-Z]/', $password)) {
        return 'Password needs at least 1 capital letter.';
    }
    // Rule 5: at least one number
    if (!preg_match('/[0-9]/', $password)) {
        return 'Password needs at least 1 number.';
    }
    // All rules passed
    return null;
}
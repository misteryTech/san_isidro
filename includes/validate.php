<?php
/**
 * Input rules shared by the registration handlers.
 * The same rules run in the browser (assets/js/input_rules.js); these are
 * the ones that count, since a browser check can be bypassed.
 */

const FIELD_RULES = [
    // letters (incl. ñ/accents), spaces, period, hyphen, apostrophe
    'name'   => ['re' => "/^\\p{L}[\\p{L} .'\\-]*$/u", 'max' => 50,
                 'msg' => "%s may only contain letters, spaces, period (.), hyphen (-) and apostrophe (')."],
    // e.g. SC/R12-2026-00247
    'osca'   => ['re' => "/^[A-Za-z0-9][A-Za-z0-9\\/\\-_ ]*$/", 'max' => 30,
                 'msg' => "%s may only contain letters, numbers, slash (/), hyphen (-) and underscore (_)."],
    // addresses / free text
    'text'   => ['re' => "/^[\\p{L}\\p{N} .,'#\\/()\\-]*$/u", 'max' => 150,
                 'msg' => "%s may only contain letters, numbers, spaces and . , - ' # / ( )"],
    'mobile' => ['re' => "/^09\\d{9}$/D", 'max' => 11,
                 'msg' => "%s must be 11 digits and start with 09 (e.g. 09171234567)."],
    'email'  => ['re' => null, 'max' => 100,           // checked with FILTER_VALIDATE_EMAIL
                 'msg' => "%s must be a valid email address (e.g. name@example.com)."],
];

/**
 * Check fields against FIELD_RULES.
 *   $rules = ['first_name' => ['name', 'First name', true], ...]   // [rule, label, required]
 * Returns the first error message, or null when everything is valid.
 */
function validate_fields(array $data, array $rules)
{
    foreach ($rules as $field => [$rule, $label, $required]) {
        $value = trim((string) ($data[$field] ?? ''));
        if ($value === '') {
            if ($required) return "$label is required.";
            continue;
        }
        $r = FIELD_RULES[$rule];
        if (mb_strlen($value) > $r['max']) {
            return "$label is too long (maximum {$r['max']} characters).";
        }
        $valid = $r['re'] === null
            ? filter_var($value, FILTER_VALIDATE_EMAIL) !== false
            : preg_match($r['re'], $value) === 1;
        if (!$valid) {
            return sprintf($r['msg'], $label);
        }
    }
    return null;
}

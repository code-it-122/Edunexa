<?php
/**
 * CASPA School OS – JSON response helpers
 *
 * All API endpoints must use these functions and nothing else
 * for output, so the contract {"ok":bool,...} is always honoured.
 *
 * Functions
 *   json_ok($data, $status)    – {"ok":true,"data":...}
 *   json_fail($error, $status) – {"ok":false,"error":"..."}
 *   validate_input($rules)      – validate $_POST fields; calls json_fail on error
 */

declare(strict_types=1);

/**
 * Send a successful JSON response and exit.
 *
 * @param mixed $data   Payload to send under the "data" key.
 * @param int   $status HTTP status code (default 200).
 */
function json_ok(mixed $data = null, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode(['ok' => true, 'data' => $data], JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Send an error JSON response and exit.
 *
 * @param string $error  Human-readable error message.
 * @param int    $status HTTP status code (default 422 for validation errors).
 */
function json_fail(string $error, int $status = 422): never
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode(['ok' => false, 'error' => $error], JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Validate POST fields against simple rules.
 * Calls json_fail(422) automatically if validation fails.
 *
 * Rules per field (pipe-separated):
 *   required            – must be present and non-empty
 *   email               – must be a valid email address
 *   int                 – must be numeric
 *   min:N               – string length >= N
 *   max:N               – string length <= N
 *   in:a,b,c            – value must be one of listed options
 *   date                – must be a real calendar date (YYYY-MM-DD)
 *   past_date           – must be a real calendar date not in the future
 *   phone               – must be a valid phone number (7–20 chars, >=7 digits)
 *   exists:table.column – value must exist in table.column
 *
 * @param array<string, string>      $rules   ['field' => 'required|email|min:6']
 * @param array<string, mixed>|null  $source  Optional input source (defaults to $_POST)
 * @return array<string, string>              Trimmed & validated values
 */
function validate_input(array $rules, ?array $source = null): array
{
    $input  = $source ?? $_POST;
    $values = [];
    $errors = [];

    foreach ($rules as $field => $ruleStr) {
        $fieldRules = explode('|', $ruleStr);
        $raw        = $input[$field] ?? '';
        $value      = trim((string) $raw);
        $label      = ucfirst(str_replace('_', ' ', $field));

        foreach ($fieldRules as $rule) {
            [$ruleName, $param] = array_pad(explode(':', $rule, 2), 2, null);

            switch ($ruleName) {
                case 'required':
                    if ($value === '') {
                        $errors[$field] = "{$label} is required.";
                    }
                    break;

                case 'email':
                    if ($value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                        $errors[$field] = "{$label} must be a valid email address.";
                    }
                    break;

                case 'int':
                    if ($value !== '' && !ctype_digit($value)) {
                        $errors[$field] = "{$label} must be an integer.";
                    }
                    break;

                case 'min':
                    if ($value !== '' && mb_strlen($value) < (int) $param) {
                        $errors[$field] = "{$label} must be at least {$param} characters.";
                    }
                    break;

                case 'max':
                    if ($value !== '' && mb_strlen($value) > (int) $param) {
                        $errors[$field] = "{$label} must be at most {$param} characters.";
                    }
                    break;

                case 'in':
                    $allowed = explode(',', (string) $param);
                    if ($value !== '' && !in_array($value, $allowed, true)) {
                        $errors[$field] = "{$label} has an invalid value.";
                    }
                    break;

                case 'date':
                case 'past_date':
                    if ($value !== '') {
                        $dt   = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
                        $errs = DateTimeImmutable::getLastErrors();
                        $hasErr = is_array($errs) && ($errs['warning_count'] > 0 || $errs['error_count'] > 0);
                        if (!$dt || $hasErr || $dt->format('Y-m-d') !== $value) {
                            $errors[$field] = "{$label} must be a valid calendar date (YYYY-MM-DD).";
                        } elseif ($ruleName === 'past_date' && $dt > new DateTimeImmutable('today')) {
                            $errors[$field] = "{$label} cannot be in the future.";
                        }
                    }
                    break;

                case 'phone':
                    if ($value !== '') {
                        $digits = preg_replace('/\D/', '', $value);
                        if (!preg_match('/^\+?[0-9\s\-().]{7,20}$/', $value) || strlen((string) $digits) < 7) {
                            $errors[$field] = "{$label} must be a valid phone number.";
                        }
                    }
                    break;

                case 'exists':
                    if ($value !== '') {
                        $parts = explode('.', (string) $param, 2);
                        if (count($parts) !== 2
                            || !preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $parts[0])
                            || !preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $parts[1])) {
                            $errors[$field] = "{$label} validation rule is invalid.";
                            break;
                        }
                        [$tbl, $col] = $parts;
                        require_once __DIR__ . '/db.php';
                        $st = db()->prepare("SELECT 1 FROM `{$tbl}` WHERE `{$col}` = :val LIMIT 1");
                        $st->execute([':val' => $value]);
                        if (!$st->fetchColumn()) {
                            $errors[$field] = "{$label} references a record that does not exist.";
                        }
                    }
                    break;
            }

            // Stop checking further rules for this field once an error is found
            if (isset($errors[$field])) {
                break;
            }
        }

        $values[$field] = $value;
    }

    if (!empty($errors)) {
        json_fail(implode(' ', $errors), 422);
    }

    return $values;
}

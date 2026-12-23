<?php
/**
 * CASPA School OS – Environment-driven configuration (Vercel / containers)
 *
 * Copied to config/config.php at image build time only when no local
 * config.php exists. Local XAMPP installs keep using their own config.php.
 *
 * Environment variables:
 *   DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS, DB_SSL (1 = require TLS)
 *   APP_URL (optional, derived from the request when empty)
 *   APP_ENV (default: production), APP_DEBUG (default: 0), SESSION_NAME
 */

function caspa_env(string $key, string $default = ''): string
{
    $value = getenv($key);
    if ($value === false || $value === '') {
        $value = $_SERVER[$key] ?? $_ENV[$key] ?? $default;
    }
    return (string) $value;
}

define('DB_HOST', caspa_env('DB_HOST', 'localhost'));
define('DB_PORT', caspa_env('DB_PORT', '3306'));
define('DB_NAME', caspa_env('DB_NAME', 'edunexa'));
define('DB_USER', caspa_env('DB_USER', 'root'));
define('DB_PASS', caspa_env('DB_PASS', ''));
define('DB_SSL', caspa_env('DB_SSL', '0') === '1');
define('DB_CHARSET', 'utf8mb4');

$caspaForwardedProto = strtolower(explode(',', $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')[0]);
$caspaIsHttps = $caspaForwardedProto === 'https'
    || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');

$caspaAppUrl = rtrim(caspa_env('APP_URL'), '/');
if ($caspaAppUrl === '' && !empty($_SERVER['HTTP_HOST'])) {
    $caspaHost = preg_replace('/[^A-Za-z0-9.\-:]/', '', (string) $_SERVER['HTTP_HOST']);
    $caspaAppUrl = ($caspaIsHttps ? 'https://' : 'http://') . $caspaHost;
}

define('APP_URL', $caspaAppUrl);
define('APP_SECURE_COOKIE', $caspaIsHttps || str_starts_with(strtolower(APP_URL), 'https://'));
define('APP_ENV', caspa_env('APP_ENV', 'production'));
define('APP_DEBUG', caspa_env('APP_DEBUG', '0') === '1');
define('SESSION_NAME', caspa_env('SESSION_NAME', 'caspa_session'));

unset($caspaForwardedProto, $caspaIsHttps, $caspaAppUrl, $caspaHost);

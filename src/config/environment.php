<?php
/*
|--------------------------------------------------------------------------
| UNIFIED ENVIRONMENT CONFIGURATION
|--------------------------------------------------------------------------
*/

define('DATABASE_HOST', getenv('DATABASE_HOST') ?: 'localhost');
define('DATABASE_PORT', filter_var(getenv('DATABASE_PORT'), FILTER_VALIDATE_INT) ?: 3306);
define('DATABASE_NAME', getenv('DATABASE_NAME') ?: 'qrcode');
define('TYPE', getenv('TYPE') ?: 'local');
$isNonLocalEnv = in_array(strtolower(TYPE), ['docker', 'prod', 'production'], true);
define('DATABASE_USER', getenv('DATABASE_USER') ?: ($isNonLocalEnv ? '' : 'root'));
define('DATABASE_PASSWORD', getenv('DATABASE_PASSWORD') !== false ? getenv('DATABASE_PASSWORD') : ($isNonLocalEnv ? '' : 'root'));
define('DATABASE_PREFIX', getenv('DATABASE_PREFIX') !== false ? getenv('DATABASE_PREFIX') : 'qr_');
define('DATABASE_CHARSET', getenv('DATABASE_CHARSET') ?: 'utf8mb4');
define('DATABASE_PERSISTENT', getenv('DATABASE_PERSISTENT') !== false ? filter_var(getenv('DATABASE_PERSISTENT'), FILTER_VALIDATE_BOOLEAN) : true);
// BASE_URL must contain only the site origin (scheme, host, optional port, e.g. "https://localhost" or "https://example.com").
// Do not include subfolder paths or trailing slashes, as SCRIPT_FOLDER is appended automatically.
define('BASE_URL', getenv('BASE_URL') ?: 'http://localhost');
define('FORCE_HTTPS', filter_var(getenv('FORCE_HTTPS'), FILTER_VALIDATE_BOOLEAN));
define('TRUSTED_PROXIES', getenv('TRUSTED_PROXIES') !== false ? getenv('TRUSTED_PROXIES') : '');
define('QRCODE_GENERATOR', getenv('QRCODE_GENERATOR') ?: 'internal-endroid.qrcode'); // options: internal-endroid.qrcode (default, with Endroid) or external-api.qrserver.com
// Optional site-wide home or support link shown on public QR scan error pages (http://, https://, or mailto:)
define('ERROR_SUPPORT_URL', getenv('ERROR_SUPPORT_URL') !== false ? trim((string)getenv('ERROR_SUPPORT_URL')) : '');
define('ERROR_SUPPORT_LABEL', getenv('ERROR_SUPPORT_LABEL') !== false ? trim((string)getenv('ERROR_SUPPORT_LABEL')) : '');

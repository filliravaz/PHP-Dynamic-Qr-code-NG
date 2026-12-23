<?php
//Note: This file should be included first in every php page.
require_once ('environment.php');

if (defined('TYPE') && in_array(strtolower(TYPE), ['dev', 'development', 'debug'], true)) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL & ~E_NOTICE & ~E_DEPRECATED);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
}

define('BASE_PATH', dirname(dirname(__FILE__)));
require_once BASE_PATH . '/helpers/helpers.php';
require_once BASE_PATH . '/helpers/auth_helpers.php';

if (session_status() === PHP_SESSION_NONE) {
    $isSecure = isHttpsRequest();
    ini_set('session.cookie_httponly', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_samesite', 'Lax');
    if ($isSecure) {
        ini_set('session.cookie_secure', '1');
    }
}

if (!headers_sent()) {
    header("X-Frame-Options: SAMEORIGIN");
    header("X-Content-Type-Options: nosniff");
    header("Referrer-Policy: strict-origin-when-cross-origin");
    $cspNonce = cspNonce();
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-{$cspNonce}'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com data:; img-src 'self' data: blob:; connect-src 'self'; frame-ancestors 'self';");
    if (isHttpsRequest()) {
        header("Strict-Transport-Security: max-age=31536000; includeSubDomains");
    }
}

define('CURRENT_PAGE', basename(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? ''));
define('SCRIPT_NAME', ltrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/'));

if(SCRIPT_NAME === "")
    define('SCRIPT_FOLDER', "");
else
    define('SCRIPT_FOLDER', "/" . SCRIPT_NAME);

require_once BASE_PATH . '/lib/MysqliDb/MysqliDb.php';
require_once BASE_PATH . '/lib/Database/MigrationManager.php';

/* SAVED QR CODES */
//You can change the folder where the qr code will be saved
define('SAVED_QRCODE_FOLDER', './saved_qrcode/');
define('SAVED_QRCODE_DIRECTORY', BASE_PATH.'/saved_qrcode/');
$siteOrigin = rtrim(base_url(), '/');
define('SAVED_QRCODE_URL', $siteOrigin . SCRIPT_FOLDER .'/saved_qrcode/');

//You can change the page name for the redirect and the search parameter (the default is "id")
define('READ_PATH', $siteOrigin . SCRIPT_FOLDER . '/read.php?id=');


/**
 * Resolve the host string passed to MysqliDb, applying the `p:` persistent
 * connection prefix when persistent connections are enabled and permitted by PHP.
 *
 * Keeping DATABASE_HOST unmodified preserves MigrationManager marker hashing and
 * diagnostic messages while allowing warm Apache workers to reuse TCP/MariaDB
 * connections across requests.
 *
 * @param bool $persistent Whether to use a persistent connection when enabled.
 * @return string Host string suitable for MysqliDb/mysqli.
 */
function getDatabaseConnectionHost(bool $persistent = true): string {
    $host = (string)DATABASE_HOST;
    if ($host === '') {
        return $host;
    }

    $hasPersistentPrefix = (stripos($host, 'p:') === 0);
    if (!$persistent) {
        return $hasPersistentPrefix ? substr($host, 2) : $host;
    }

    $usePersistent = defined('DATABASE_PERSISTENT') && DATABASE_PERSISTENT;
    $allowPersistent = filter_var(ini_get('mysqli.allow_persistent'), FILTER_VALIDATE_BOOLEAN);
    if ($usePersistent && $allowPersistent && !$hasPersistentPrefix) {
        return 'p:' . $host;
    }

    return $host;
}

/**
 * Retrieve the singleton instance of the database connection wrapper (MysqliDb).
 *
 * Configures connection parameters from environment constants and disables
 * default mysqli exception reporting so MysqliDb can manage return statuses
 * and internal error logging gracefully in PHP 8.1+ (ERR-04).
 *
 * @return MysqliDb The initialized singleton database wrapper instance.
 */
function getDbInstance() {
    static $instance = null;
    if ($instance === null) {
        if (function_exists('mysqli_report')) {
            mysqli_report(MYSQLI_REPORT_OFF);
        }

        $candidate = null;
        $mysqli = null;
        $maxRetries = 3;
        $usingPersistent = false;

        for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
            try {
                // Prefer persistent connections on initial attempts; fall back to a fresh
                // non-persistent connection on the final retry if a pooled handle is stale
                // or the persistent pool is exhausted.
                $dbHost = getDatabaseConnectionHost($attempt < $maxRetries);
                $usingPersistent = (stripos($dbHost, 'p:') === 0);

                $candidate = new MysqliDb (Array (
                    'host' => $dbHost,
                    'username' => DATABASE_USER,
                    'password' => DATABASE_PASSWORD,
                    'db'=> DATABASE_NAME,
                    'port' => DATABASE_PORT,
                    'prefix' => DATABASE_PREFIX,
                    'charset' => DATABASE_CHARSET));

                $mysqli = $candidate->mysqli();

                // Guard against silent set_charset() or handshake failures on reused
                // persistent handles (e.g. server closed an idle socket on wait_timeout).
                if ($mysqli->connect_errno !== 0 || $mysqli->errno !== 0) {
                    $errno = $mysqli->connect_errno ?: $mysqli->errno;
                    $error = $mysqli->connect_error ?: $mysqli->error;
                    $candidate->disconnect();
                    throw new \RuntimeException('Database connection health check failed (' . $errno . '): ' . $error, $errno);
                }

                break;
            } catch (\Throwable $e) {
                if ($candidate !== null) {
                    try {
                        $candidate->disconnect();
                    } catch (\Throwable $ignored) {
                    }
                }
                $candidate = null;
                $mysqli = null;
                if ($attempt === $maxRetries) {
                    throw $e;
                }
                sleep(1);
            }
        }

        if ($usingPersistent && $mysqli instanceof \mysqli) {
            register_shutdown_function(static function () use ($mysqli): void {
                try {
                    // Drain any unconsumed client-side multi-query results so the
                    // persistent connection is never returned to the worker pool
                    // in a "Commands out of sync" state.
                    while ($mysqli->more_results()) {
                        $mysqli->next_result();
                        if ($res = $mysqli->store_result()) {
                            $res->free();
                        }
                    }
                } catch (\Throwable $ignored) {
                    // Connection may already be closed or disconnected during shutdown.
                }
            });
        }

        MigrationManager::ensureMigrated($mysqli);
        $instance = $candidate;
    }
    return $instance;
}

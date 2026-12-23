<?php
require_once './config/config.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

// SEC-08: Protect logout against CSRF
$token = $_POST['csrf_token'] ?? null;
if (!empty($_SESSION['user_logged_in'])) {
    if (!$token || !validateCsrfToken($token, false)) {
        releaseSessionLock();
        header('Location: index.php');
        exit;
    }
}

$rawUserId = $_SESSION['user_id'] ?? null;
$userId = (is_int($rawUserId) || (is_string($rawUserId) && ctype_digit($rawUserId))) && (int)$rawUserId > 0
    ? (int)$rawUserId
    : null;
$seriesId = validateRememberMeCookieToken($_COOKIE['series_id'] ?? null, 16, 60);
$rememberToken = validateRememberMeCookieToken($_COOKIE['remember_token'] ?? null, 16, 128);
releaseSessionLock();

// Revoke persistent remember-me session in the database
if ($userId !== null) {
    try {
        $db = getDbInstance();
        $db->where('id', $userId);
        $db->update('users', [
            'series_id' => null,
            'remember_token' => null,
            'expires' => null
        ]);
    } catch (\Throwable $e) {
        // Continue logout cleanup
    }
} elseif ($seriesId !== null && $rememberToken !== null) {
    try {
        $db = getDbInstance();
        $db->where('series_id', (string)$seriesId);
        $row = $db->getOne('users', ['id', 'remember_token']);
        if (
            is_array($row) &&
            !empty($row['id']) &&
            !empty($row['remember_token']) &&
            is_string($row['remember_token']) &&
            password_verify($rememberToken, $row['remember_token'])
        ) {
            $db->where('id', (int)$row['id']);
            $db->update('users', [
                'series_id' => null,
                'remember_token' => null,
                'expires' => null
            ]);
        }
    } catch (\Throwable $e) {
        // Continue logout cleanup
    }
}

withSessionWrite(function () {
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
});

if (isset($_COOKIE['series_id']) || isset($_COOKIE['remember_token'])) {
	clearAuthCookie();
}

header('Clear-Site-Data: "cache"');
header('Location: login.php');
exit;

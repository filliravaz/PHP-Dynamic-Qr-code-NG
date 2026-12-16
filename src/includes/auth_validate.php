<?php

// If user is not logged in, redirect to login.php page.
if (empty($_SESSION['user_logged_in']) || $_SESSION['user_logged_in'] !== true || empty($_SESSION['user_id'])) {
	releaseSessionLock();
	header('Location: login.php');
	exit;
}

// Release the session lock before querying the database; reopen briefly only if state must change
releaseSessionLock();

// Validate session_version against database record to reject outdated sessions
$db = getDbInstance();
$db->where('id', (int)$_SESSION['user_id']);
$authUser = $db->getOne('users', ['id', 'session_version', 'must_change_password', 'type']);

if (!$authUser) {
	clearAuthCookie();
	withSessionWrite(function () {
		$_SESSION = [];
		if (session_status() === PHP_SESSION_ACTIVE) {
			session_destroy();
		}
	});
	header('Location: login.php');
	exit;
}

$currentSessionVersion = (int)($authUser['session_version'] ?? 1);
$activeSessionVersion  = isset($_SESSION['session_version']) ? (int)$_SESSION['session_version'] : 0;

if ($activeSessionVersion !== $currentSessionVersion) {
	// Session was invalidated (e.g. password changed on another device or by admin)
	clearAuthCookie();
	withSessionWrite(function () {
		$_SESSION = [];
		if (session_status() === PHP_SESSION_ACTIVE) {
			session_destroy();
		}
	});
	header('Location: login.php');
	exit;
}

// Compare role and must_change_password against DB and persist only when values differ
$dbType = $authUser['type'];
$typeChanged = (!array_key_exists('type', $_SESSION) || $_SESSION['type'] !== $dbType);
$mustChange = !empty($authUser['must_change_password']);
$mustChangeChanged = $mustChange
	? (($_SESSION['must_change_password'] ?? null) !== true)
	: array_key_exists('must_change_password', $_SESSION);

if ($typeChanged || $mustChangeChanged) {
	withSessionWrite(function () use ($typeChanged, $dbType, $mustChangeChanged, $mustChange) {
		if ($typeChanged) {
			$_SESSION['type'] = $dbType;
		}
		if ($mustChangeChanged) {
			if ($mustChange) {
				$_SESSION['must_change_password'] = true;
			} else {
				unset($_SESSION['must_change_password']);
			}
		}
	});
}

// If account is marked to change password, restrict access until password is changed
if ($mustChange) {
	$currentScript = basename($_SERVER['SCRIPT_NAME'] ?? '');
	if ($currentScript !== 'change_password.php' && $currentScript !== 'logout.php') {
		header('Location: change_password.php');
		exit;
	}
}

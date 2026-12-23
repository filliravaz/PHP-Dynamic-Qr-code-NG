<?php

require_once 'config/config.php';
session_start();

if ($_SERVER['REQUEST_METHOD'] === 'POST')
{
	// Validate CSRF token (SEC-07)
	if (!validateCsrfToken()) {
		withSessionWrite(function () {
			$_SESSION['login_failure'] = 'Invalid or expired session token. Please try again.';
		});
		header('Location: login.php');
		exit;
	}

	// Release session lock before rate-limit DB queries, bcrypt verification, remember-me hashing, and delays
	releaseSessionLock();

	$username = filter_input(INPUT_POST, 'username', FILTER_UNSAFE_RAW);
	$username = is_string($username) ? trim($username) : '';
	$password = (string)($_POST['password'] ?? '');
	$remember = filter_input(INPUT_POST, 'remember');

	$clientIp = getClientIp();

	// Check rate limit: maximum 5 attempts per 15 minutes (SEC-07)
	if (!checkLoginRateLimit($username, $clientIp, 5, 15)) {
		failLoginWithDelay('Too many failed login attempts. Please wait 15 minutes before trying again.');
	}

	// Pre-record login attempt before user lookup; fail closed if recording fails
	if (!recordLoginAttempt($username, $clientIp)) {
		failLoginWithDelay('Unable to process login request. Please try again.');
	}

	// Get DB instance.
	$db = getDbInstance();

	$db->where('username', $username);
	$row = $db->getOne('users');

	if ($row && !empty($row['password']))
    {
		$db_password = $row['password'];
		$user_id = $row['id'];

		if (password_verify($password, $db_password))
        {
			// Authentication successful: clear failed attempts
			clearLoginAttempts($username, $clientIp);

			if ($remember)
            {
				issueRememberMeToken($db, (int)$user_id);
			}

			completeUserLogin($row);
		}
        else
        {
			failLoginWithDelay('Invalid username or password');
		}
	}
    else
    {
		failLoginWithDelay('Invalid username or password');
	}
}
elseif (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET')
{
	releaseSessionLock();
	header('Location: login.php', true, 302);
	exit;
}
else
{
	releaseSessionLock();
	renderErrorPage(
		405,
		'Method not allowed',
		'This sign-in endpoint only accepts form submissions. Please return to the login page to sign in.',
		[
			'icon' => 'alert',
			'variant' => 'danger',
			'status_text' => 'Method not allowed',
			'action_label' => 'Go to Sign In',
			'action_url' => 'login.php',
			'headers' => ['Allow: POST'],
		]
	);
}

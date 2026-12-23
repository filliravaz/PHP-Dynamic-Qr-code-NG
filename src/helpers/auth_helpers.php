<?php
/**
 * Shared authentication session, remember-me cookie, and login redirect helpers.
 */

if (!function_exists('getAuthCookieOptions')) {
	/**
	 * Build standard security options for authentication cookies.
	 *
	 * @param int $expires Unix timestamp for cookie expiration.
	 * @return array{expires: int, path: string, secure: bool, httponly: bool, samesite: string}
	 */
	function getAuthCookieOptions(int $expires): array {
		return [
			'expires' => $expires,
			'path' => '/',
			'secure' => isHttpsRequest(),
			'httponly' => true,
			'samesite' => 'Lax',
		];
	}
}

if (!function_exists('issueRememberMeToken')) {
	/**
	 * Issue or rotate remember-me cookies and persist the hashed token for a user.
	 *
	 * @param object $db Database wrapper instance (MysqliDb).
	 * @param int $userId Authenticated user ID.
	 */
	function issueRememberMeToken($db, int $userId): void {
		$seriesId = bin2hex(random_bytes(16));
		$rememberToken = bin2hex(random_bytes(32));
		$encryptedToken = password_hash($rememberToken, PASSWORD_DEFAULT);
		$expiryTime = date('Y-m-d H:i:s', strtotime(' + 30 days'));
		$cookieOptions = getAuthCookieOptions(strtotime($expiryTime));

		setcookie('series_id', $seriesId, $cookieOptions);
		setcookie('remember_token', $rememberToken, $cookieOptions);

		$db->where('id', $userId);
		$db->update('users', [
			'series_id' => $seriesId,
			'remember_token' => $encryptedToken,
			'expires' => $expiryTime,
		]);
	}
}

if (!function_exists('completeUserLogin')) {
	/**
	 * Regenerate session ID, populate authenticated session keys, and redirect post-login.
	 *
	 * @param array<string, mixed> $userRow User record fetched from the users table.
	 */
	function completeUserLogin(array $userRow): void {
		$mustChangePassword = !empty($userRow['must_change_password']);
		withSessionWrite(function () use ($userRow, $mustChangePassword) {
			session_regenerate_id(true);
			$_SESSION['user_logged_in'] = true;
			$_SESSION['type'] = $userRow['type'];
			$_SESSION['user_id'] = (int)$userRow['id'];
			$_SESSION['session_version'] = (int)($userRow['session_version'] ?? 1);
			if ($mustChangePassword) {
				$_SESSION['must_change_password'] = true;
			}
		});

		header('Location: ' . ($mustChangePassword ? 'change_password.php' : 'index.php'));
		exit;
	}
}

if (!function_exists('failLoginWithDelay')) {
	/**
	 * Sleep briefly, flash a login failure message, and redirect to login.php.
	 */
	function failLoginWithDelay(string $message, int $delayMicroseconds = 250000): void {
		usleep($delayMicroseconds);
		withSessionWrite(function () use ($message) {
			$_SESSION['login_failure'] = $message;
		});
		header('Location: login.php');
		exit;
	}
}

if (!function_exists('clearRememberMeAndRedirectToLogin')) {
	/**
	 * Clear invalid/expired remember-me cookies and redirect to login.php.
	 */
	function clearRememberMeAndRedirectToLogin(): void {
		clearAuthCookie();
		header('Location: login.php');
		exit;
	}
}

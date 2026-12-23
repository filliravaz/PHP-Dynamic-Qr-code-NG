<?php
/**
 * Function to generate random string using cryptographically secure random_int.
 * The function takes an integer n as input and generates a string by concatenating n characters chosen randomly from a domain.
 */
function randomString($n) {

	$generated_string = "";

	$domain = "abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ1234567890";

	$len = strlen($domain);

	// Loop to create random string
	for ($i = 0; $i < $n; $i++) {
		$index = random_int(0, $len - 1);
		$generated_string .= $domain[$index];
	}

	return $generated_string;
}

/**
 * Generate cryptographically secure hex token
 */
function getSecureRandomToken($bytes = 16) {
	return bin2hex(random_bytes($bytes));
}

/**
 * Validate a dynamic QR code redirect target.
 *
 * Only absolute http/https URLs with a host are accepted. URLs carrying userinfo
 * (e.g. "https://trusted.example@evil.example/") are rejected because browsers drop
 * the userinfo and navigate to the real host, which makes the link look deceptive.
 */
function isSafeRedirectUrl($url): bool {
	if (!is_string($url)) {
		return false;
	}
	$url = trim($url);
	if ($url === '' || !preg_match('/^https?:\/\//i', $url) || !filter_var($url, FILTER_VALIDATE_URL)) {
		return false;
	}
	// Reject control characters / whitespace and backslashes that browsers may normalise differently.
	if (preg_match('/[\x00-\x20\x7f\\\\]/', $url)) {
		return false;
	}
	$parts = parse_url($url);
	if ($parts === false || empty($parts['host'])) {
		return false;
	}
	if (isset($parts['user']) || isset($parts['pass'])) {
		return false;
	}
	return true;
}

/**
 * Release the active PHP session lock early so concurrent requests from the same user are not blocked.
 *
 * Session data remains readable in $_SESSION in memory after closing the lock.
 */
if (!function_exists('releaseSessionLock')) {
function releaseSessionLock(): void {
	if (session_status() === PHP_SESSION_ACTIVE) {
		session_write_close();
	}
}
}

/**
 * Execute a short-lived session mutation atomically and immediately release the session lock.
 *
 * Reopens the session if it was previously closed (only when headers have not yet been sent),
 * invokes $callback, and guarantees session_write_close() in a finally block at the outermost call.
 *
 * @template T
 * @param callable(): T $callback
 * @return T
 */
if (!function_exists('withSessionWrite')) {
function withSessionWrite(callable $callback) {
	static $depth = 0;

	if ($depth === 0 && session_status() === PHP_SESSION_NONE && !headers_sent()) {
		session_start();
	}

	$depth++;
	try {
		return $callback();
	} finally {
		$depth--;
		if ($depth === 0 && session_status() === PHP_SESSION_ACTIVE) {
			session_write_close();
		}
	}
}
}

/**
 * Extract and clear flash messages from the session before releasing the lock or rendering HTML.
 *
 * Avoids reopening the session when none of the requested flash keys are present in $_SESSION.
 *
 * @param list<string> $keys Flash message keys to extract and clear.
 * @return array<string, mixed> Extracted flash messages keyed by type.
 */
if (!function_exists('consumeFlashMessages')) {
function consumeFlashMessages(array $keys = ['success', 'failure', 'info']): array {
	$hasAny = false;
	foreach ($keys as $key) {
		if (isset($_SESSION[$key])) {
			$hasAny = true;
			break;
		}
	}

	if (!$hasAny) {
		return [];
	}

	return withSessionWrite(function () use ($keys): array {
		$messages = [];
		foreach ($keys as $key) {
			if (isset($_SESSION[$key])) {
				$messages[$key] = $_SESSION[$key];
				unset($_SESSION[$key]);
			}
		}
		return $messages;
	});
}
}

/**
 * Strip sensitive and non-scalar values before storing form recovery input in PHP session.
 *
 * Never persists passwords, CSRF tokens, or raw uploaded file binaries.
 *
 * @param array<string, mixed> $input Raw submitted form input (e.g. $_POST).
 * @return array<string, string> Sanitized scalar values safe for session recovery.
 */
if (!function_exists('sanitizeFormRecoveryInput')) {
function sanitizeFormRecoveryInput(array $input): array {
	$sanitized = [];
	$blockedKeys = [
		'password',
		'current_password',
		'new_password',
		'confirm_password',
		'csrf_token',
		'max_file_size',
		'logo_file',
	];

	foreach ($input as $key => $value) {
		if (!is_string($key) || $key === '') {
			continue;
		}
		$lowerKey = strtolower($key);
		if (
			in_array($lowerKey, $blockedKeys, true) ||
			strpos($lowerKey, 'password') !== false ||
			strpos($lowerKey, 'csrf') !== false
		) {
			continue;
		}
		if (!is_scalar($value)) {
			continue;
		}
		$strVal = (string)$value;
		if (strlen($strVal) > 16384) {
			$strVal = substr($strVal, 0, 16384);
		}
		$sanitized[$key] = $strVal;
	}

	return $sanitized;
}
}

/**
 * Persist a one-time PRG form recovery payload in PHP session using withSessionWrite().
 *
 * @param string                    $formKey            Logical form identifier (e.g. 'static_add', 'dynamic_add', 'user_add').
 * @param array<string, mixed>      $oldInput           Submitted input to restore (sensitive keys are stripped automatically).
 * @param array<string, string>     $fieldErrors        Map of field name => plain-language error message.
 * @param string|null               $activeTab          Optional active tab slug (e.g. 'vcard', 'event', 'sepa').
 * @param string|null               $generalError       Optional top-level general error message.
 * @param bool|null                 $logoReattachNotice Explicit logo re-attach notice flag; auto-detected from $_FILES when null.
 * @return void
 */
if (!function_exists('flashFormRecovery')) {
function flashFormRecovery(
	string $formKey,
	array $oldInput = [],
	array $fieldErrors = [],
	?string $activeTab = null,
	?string $generalError = null,
	?bool $logoReattachNotice = null
): void {
	$cleanErrors = [];
	foreach ($fieldErrors as $field => $message) {
		if (!is_string($field) || $field === '') {
			continue;
		}
		$trimmed = trim((string)$message);
		if ($trimmed !== '') {
			$cleanErrors[$field] = $trimmed;
		}
	}

	$cleanGeneral = ($generalError !== null && trim($generalError) !== '') ? trim($generalError) : null;
	$cleanTab = ($activeTab !== null && trim($activeTab) !== '') ? trim($activeTab) : null;

	if ($logoReattachNotice === null) {
		$logoReattachNotice = (
			!isset($cleanErrors['logo_file']) &&
			isset($_FILES['logo_file']) &&
			is_array($_FILES['logo_file']) &&
			isset($_FILES['logo_file']['error']) &&
			(int)$_FILES['logo_file']['error'] !== UPLOAD_ERR_NO_FILE
		);
	}

	$payload = [
		'old_input' => sanitizeFormRecoveryInput($oldInput),
		'field_errors' => $cleanErrors,
		'active_tab' => $cleanTab,
		'general_error' => $cleanGeneral,
		'logo_reattach_notice' => (bool)$logoReattachNotice,
	];

	$sessionKey = 'form_recovery_' . preg_replace('/[^a-zA-Z0-9_]/', '_', $formKey);
	withSessionWrite(function () use ($sessionKey, $payload): void {
		$_SESSION[$sessionKey] = $payload;
	});
}
}

/**
 * Consume and immediately clear a one-time PRG form recovery payload using consumeFlashMessages().
 *
 * @param string $formKey Logical form identifier matching flashFormRecovery().
 * @return array{
 *     old_input: array<string, string>,
 *     field_errors: array<string, string>,
 *     active_tab: ?string,
 *     general_error: ?string,
 *     logo_reattach_notice: bool
 * }
 */
if (!function_exists('consumeFormRecovery')) {
function consumeFormRecovery(string $formKey): array {
	$default = [
		'old_input' => [],
		'field_errors' => [],
		'active_tab' => null,
		'general_error' => null,
		'logo_reattach_notice' => false,
	];

	$sessionKey = 'form_recovery_' . preg_replace('/[^a-zA-Z0-9_]/', '_', $formKey);
	$extracted = consumeFlashMessages([$sessionKey]);
	if (!isset($extracted[$sessionKey]) || !is_array($extracted[$sessionKey])) {
		return $default;
	}

	$raw = $extracted[$sessionKey];
	return [
		'old_input' => isset($raw['old_input']) && is_array($raw['old_input']) ? sanitizeFormRecoveryInput($raw['old_input']) : [],
		'field_errors' => isset($raw['field_errors']) && is_array($raw['field_errors']) ? $raw['field_errors'] : [],
		'active_tab' => isset($raw['active_tab']) && is_string($raw['active_tab']) && $raw['active_tab'] !== '' ? $raw['active_tab'] : null,
		'general_error' => isset($raw['general_error']) && is_string($raw['general_error']) && trim($raw['general_error']) !== '' ? trim($raw['general_error']) : null,
		'logo_reattach_notice' => !empty($raw['logo_reattach_notice']),
	];
}
}

/**
 * Store or retrieve the active request's consumed form recovery payload for form rendering helpers.
 *
 * @param array<string, mixed>|null $recovery Pass an array to set, or null to read without modifying.
 * @return array{
 *     old_input: array<string, string>,
 *     field_errors: array<string, string>,
 *     active_tab: ?string,
 *     general_error: ?string,
 *     logo_reattach_notice: bool
 * }
 */
if (!function_exists('activeFormRecovery')) {
function activeFormRecovery(?array $recovery = null): array {
	static $current = [
		'old_input' => [],
		'field_errors' => [],
		'active_tab' => null,
		'general_error' => null,
		'logo_reattach_notice' => false,
	];

	if ($recovery !== null) {
		$current = [
			'old_input' => isset($recovery['old_input']) && is_array($recovery['old_input']) ? $recovery['old_input'] : [],
			'field_errors' => isset($recovery['field_errors']) && is_array($recovery['field_errors']) ? $recovery['field_errors'] : [],
			'active_tab' => isset($recovery['active_tab']) && is_string($recovery['active_tab']) ? $recovery['active_tab'] : null,
			'general_error' => isset($recovery['general_error']) && is_string($recovery['general_error']) ? $recovery['general_error'] : null,
			'logo_reattach_notice' => !empty($recovery['logo_reattach_notice']),
		];
	}

	return $current;
}
}

if (!function_exists('setActiveFormRecovery')) {
function setActiveFormRecovery(array $recovery): void {
	activeFormRecovery($recovery);
}
}

if (!function_exists('resetActiveFormRecovery')) {
function resetActiveFormRecovery(): void {
	activeFormRecovery([
		'old_input' => [],
		'field_errors' => [],
		'active_tab' => null,
		'general_error' => null,
		'logo_reattach_notice' => false,
	]);
}
}

if (!function_exists('oldInputValue')) {
function oldInputValue(string $field, string $default = ''): string {
	$recovery = activeFormRecovery();
	if (array_key_exists($field, $recovery['old_input'])) {
		return (string)$recovery['old_input'][$field];
	}
	return $default;
}
}

if (!function_exists('getActiveFieldErrors')) {
function getActiveFieldErrors(): array {
	return activeFormRecovery()['field_errors'];
}
}

if (!function_exists('hasActiveFieldError')) {
function hasActiveFieldError(string $field): bool {
	$errors = getActiveFieldErrors();
	return isset($errors[$field]) && trim((string)$errors[$field]) !== '';
}
}

if (!function_exists('getFormLogoReattachNoticeText')) {
function getFormLogoReattachNoticeText(): string {
	return 'Custom logo file could not be restored after redirect; please re-select a PNG, JPG, or WebP file under 5MB.';
}
}

if (!function_exists('renderActiveFormRecoveryAlert')) {
function renderActiveFormRecoveryAlert(string $actionPhrase = 'submitting the form'): string {
	$recovery = activeFormRecovery();
	if ($recovery === null) {
		return '';
	}

	$messages = [];
	if (!empty($recovery['general_error']) && is_string($recovery['general_error'])) {
		$messages[] = $recovery['general_error'];
	}
	if (!empty($recovery['field_errors']) && is_array($recovery['field_errors'])) {
		foreach ($recovery['field_errors'] as $msg) {
			if (is_string($msg) && trim($msg) !== '') {
				$messages[] = $msg;
			}
		}
	}
	if (!empty($recovery['logo_reattach_notice']) && empty($recovery['field_errors']['logo_file'])) {
		$messages[] = getFormLogoReattachNoticeText();
	}

	if (empty($messages)) {
		return '';
	}

	$count = count($messages);
	$heading = 'Please fix ' . $count . ($count === 1 ? ' issue' : ' issues') . ' before ' . $actionPhrase;

	return renderErrorSummaryAlert($messages, [], [], [
		'heading' => $heading,
		'dismissible' => true,
		'class' => 'mb-3',
	]);
}
}

/**
 * Regenerate CSRF token in session and immediately release the session lock.
 */
function regenerateCsrfToken() {
	return withSessionWrite(function () {
		$_SESSION['csrf_token'] = bin2hex(random_bytes(32));
		return $_SESSION['csrf_token'];
	});
}

/**
 * Return the CSRF token from memory, initializing it atomically if missing.
 */
if (!function_exists('getCsrfToken')) {
function getCsrfToken() {
	if (!empty($_SESSION['csrf_token']) && is_string($_SESSION['csrf_token'])) {
		return $_SESSION['csrf_token'];
	}
	return withSessionWrite(function () {
		if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
			$_SESSION['csrf_token'] = bin2hex(random_bytes(32));
		}
		return $_SESSION['csrf_token'];
	});
}
}

/**
 * Validate CSRF token from request and optionally rotate it (defaults to true).
 */
function validateCsrfToken($token = null, $rotate = true) {
	$startedHere = false;
	if (
		session_status() === PHP_SESSION_NONE &&
		(!isset($_SESSION) || !array_key_exists('csrf_token', $_SESSION)) &&
		!headers_sent()
	) {
		session_start();
		$startedHere = true;
	}
	if ($token === null) {
		$token = $_POST['csrf_token'] ?? '';
	}
	if (
		empty($_SESSION['csrf_token']) ||
		!is_string($_SESSION['csrf_token']) ||
		!is_string($token) ||
		$token === '' ||
		!hash_equals($_SESSION['csrf_token'], $token)
	) {
		if ($startedHere) {
			releaseSessionLock();
		}
		return false;
	}
	if ($rotate) {
		regenerateCsrfToken();
	} elseif ($startedHere) {
		releaseSessionLock();
	}
	return true;
}

/**
 * Determine whether a given IP address matches configured TRUSTED_PROXIES.
 *
 * Checks explicit IP matches, wildcard '*', and CIDR subnets. Handles edge bitshifts
 * correctly on 64-bit PHP architectures (SEC-03).
 *
 * @param string|null $ip The IP address to test.
 * @return bool True if the IP matches a configured trusted proxy, false otherwise.
 */
function isTrustedProxy($ip) {
	if (empty($ip) || !is_string($ip)) {
		return false;
	}
	$trustedProxies = defined('TRUSTED_PROXIES') ? TRUSTED_PROXIES : getenv('TRUSTED_PROXIES');
	if (empty($trustedProxies) || !is_string($trustedProxies)) {
		return false;
	}
	$proxyList = array_map('trim', explode(',', $trustedProxies));
	foreach ($proxyList as $proxy) {
		if ($proxy === '*' || $proxy === $ip) {
			return true;
		}
		if (strpos($proxy, '/') !== false) {
			[$subnet, $bits] = explode('/', $proxy, 2);
			if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && filter_var($subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
				if (!preg_match('/^(?:0|[1-9]\d*)$/', $bits)) {
					continue;
				}
				$bitNum = (int)$bits;
				if ($bitNum > 32) {
					continue;
				}
				if ($bitNum === 0) {
					return true;
				}
				if ($bitNum > 0 && $bitNum <= 32) {
					$ipLong = ip2long($ip);
					$subnetLong = ip2long($subnet);
					$mask = (-1 << (32 - $bitNum)) & 0xFFFFFFFF;
					if (($ipLong & $mask) === ($subnetLong & $mask)) {
						return true;
					}
				}
			}
		}
	}
	return false;
}

/**
 * Retrieve the verified client IP address.
 *
 * Trusts X-Forwarded-For only when the direct remote address is a configured trusted proxy.
 * Traverses forwarded IP entries from right to left (most recent proxy backwards),
 * discarding trusted proxies until reaching the first untrusted upstream IP to prevent
 * header spoofing (SEC-02).
 *
 * @return string The resolved client IP address.
 */
function getClientIp() {
	$remoteAddr = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
	if (!isTrustedProxy($remoteAddr)) {
		return $remoteAddr;
	}

	if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
		$forwarded = array_map('trim', explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']));
		$reversed = array_reverse($forwarded);
		foreach ($reversed as $ip) {
			if (filter_var($ip, FILTER_VALIDATE_IP)) {
				if (!isTrustedProxy($ip)) {
					return $ip;
				}
			}
		}
	}

	return $remoteAddr;
}

/**
 * Determine whether the current request is over HTTPS.
 * Derives HTTPS from FORCE_HTTPS or public BASE_URL, direct server detection,
 * and honors X-Forwarded-Proto only when the request originates from a configured trusted proxy.
 */
function isHttpsRequest() {
	// 1. Force HTTPS configuration
	if (defined('FORCE_HTTPS') && FORCE_HTTPS) {
		return true;
	}
	$forceHttps = getenv('FORCE_HTTPS');
	if ($forceHttps !== false && filter_var($forceHttps, FILTER_VALIDATE_BOOLEAN)) {
		return true;
	}

	// 2. Derive from public BASE_URL
	if (defined('BASE_URL') && is_string(BASE_URL) && stripos(BASE_URL, 'https://') === 0) {
		return true;
	}

	// 3. Direct server detection
	if (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') {
		return true;
	}
	if (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443) {
		return true;
	}

	// 4. Honor X-Forwarded-Proto only from a configured trusted proxy
	$remoteAddr = $_SERVER['REMOTE_ADDR'] ?? '';
	if ($remoteAddr !== '' && isTrustedProxy($remoteAddr) && !empty($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
		$forwardedProto = strtolower(trim(explode(',', $_SERVER['HTTP_X_FORWARDED_PROTO'])[0]));
		if ($forwardedProto === 'https') {
			return true;
		}
	}

	return false;
}

/**
 * Clear Auth Cookie
 */
function clearAuthCookie() {
	if (!function_exists('getAuthCookieOptions')) {
		require_once __DIR__ . '/auth_helpers.php';
	}
	$clearOptions = getAuthCookieOptions(time() - 3600);
	unset($_COOKIE['series_id']);
	unset($_COOKIE['remember_token']);
	setcookie('series_id', '', $clearOptions);
	setcookie('remember_token', '', $clearOptions);
}

/**
 * Validate a remember-me cookie token (`series_id` or `remember_token`).
 *
 * Strictly requires a non-empty string containing only ASCII alphanumeric characters
 * within the allowed length bounds. Returns null for arrays, booleans, empty strings,
 * or malformed values so callers never pass boolean false (which MysqliDb binds as int 0)
 * into database queries.
 *
 * Supports both current hex tokens (32-char series_id / 64-char remember_token from
 * bin2hex(random_bytes(...))) and legacy pre-rotation alphanumeric tokens.
 *
 * @param mixed $value Raw cookie value (e.g. from $_COOKIE).
 * @param int $minLength Minimum allowed token length.
 * @param int $maxLength Maximum allowed token length.
 * @return ?string The validated token string, or null if invalid.
 */
if (!function_exists('validateRememberMeCookieToken')) {
function validateRememberMeCookieToken($value, int $minLength = 16, int $maxLength = 60): ?string {
	if (!is_string($value)) {
		return null;
	}
	$len = strlen($value);
	if ($len < $minLength || $len > $maxLength) {
		return null;
	}
	if (preg_match('/\A[A-Za-z0-9]+\z/', $value) !== 1) {
		return null;
	}
	return $value;
}
}

/**
 * Sanitize and clean raw input string data.
 *
 * @param string $data The raw input string.
 * @return string The sanitized string safe for output.
 */
function clean_input($data) {
	$data = trim($data);
	$data = stripslashes($data);
	$data = htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
	return $data;
}

/**
 * Generate Bootstrap pagination HTML markup for table views.
 *
 * Preserves allowed search and sorting query parameters across page changes
 * and applies proper active class styling (BUG-04).
 *
 * @param int $current_page The current active page number.
 * @param int $total_pages The total number of pages available.
 * @param string $base_url Target URL for pagination links.
 * @return string|false HTML markup string, or false if total pages <= 1.
 */
function paginationLinks($current_page, $total_pages, $base_url) {

	if ($total_pages <= 1) {
		return false;
	}

	$html = '';

	$allowedParams = ['search_str', 'order_by', 'order_dir'];
	$queryParams = [];
	foreach ($allowedParams as $param) {
		if (isset($_GET[$param]) && is_scalar($_GET[$param]) && (string)$_GET[$param] !== '') {
			$queryParams[$param] = (string)$_GET[$param];
		}
	}

	$buildUrl = function($pageNum) use ($base_url, $queryParams) {
		$params = array_merge($queryParams, ['page' => $pageNum]);
		return htmlspecialchars($base_url . '?' . http_build_query($params), ENT_QUOTES, 'UTF-8');
	};

	$html = '<nav aria-label="Pagination"><ul class="pagination pagination-sm m-0 float-right">';

	if ($current_page == 1) {
		$html .= '<li class="page-item disabled"><span class="page-link" aria-disabled="true">First</span></li>';
	} else {
		$html .= '<li class="page-item"><a class="page-link" href="' . $buildUrl(1) . '">First</a></li>';
	}

	if ($current_page > 5) {
		$i = $current_page - 4;
	} else {
		$i = 1;
	}

	for (; $i <= ($current_page + 4) && ($i <= $total_pages); $i++) {
		$is_current = ((int)$current_page === (int)$i);
		$li_class = $is_current ? ' active' : '';
		$aria_current = $is_current ? ' aria-current="page"' : '';

		$html .= '<li class="page-item' . $li_class . '"><a class="page-link" href="' . $buildUrl($i) . '"' . $aria_current . '>' . $i . '</a></li>';

		if ($i == $current_page + 4 && $i < $total_pages) {
			$html .= '<li class="page-item disabled"><span class="page-link" aria-disabled="true">...</span></li>';
		}
	}

	if ($current_page == $total_pages) {
		$html .= '<li class="page-item disabled"><span class="page-link" aria-disabled="true">Last</span></li>';
	} else {
		$html .= '<li class="page-item"><a class="page-link" href="' . $buildUrl($total_pages) . '">Last</a></li>';
	}

	$html .= '</ul></nav>';

	return $html;
}

/**
 * Retrieve the application base URL from configuration or environment.
 *
 * @return string The base URL string.
 */
function base_url() {
    require_once(__DIR__ . '/../config/environment.php');
    if (defined('BASE_URL') && BASE_URL !== null) {
        $rawUrl = (string)BASE_URL;
        $parts = parse_url($rawUrl);
        if (!empty($parts['scheme']) && !empty($parts['host'])) {
            $origin = $parts['scheme'] . '://' . $parts['host'];
            if (!empty($parts['port'])) {
                $origin .= ':' . $parts['port'];
            }
            return $origin;
        }
        return rtrim($rawUrl, '/');
    } else {
        return sprintf(
            "%s://%s:%s",
            isHttpsRequest() ? 'https' : 'http',
            $_SERVER['SERVER_NAME'] ?? 'localhost',
            $_SERVER['SERVER_PORT'] ?? '80'
        );
    }
}

/**
 * Check rate limit for authentication actions (SEC-01).
 *
 * Limits by composite (username, client IP) to prevent unauthenticated global
 * account lockouts, while also enforcing an overall per-IP threshold to deter
 * distributed dictionary attacks.
 *
 * @param string|null $username The username attempting login.
 * @param string $ip The requesting client IP address.
 * @param int $maxAttempts Maximum allowed failed attempts before locking out the composite pair.
 * @param int $decayMinutes Window duration in minutes for counting failed attempts.
 * @return bool True if allowed, false if rate limit exceeded.
 */
function checkLoginRateLimit($username, $ip, $maxAttempts = 5, $decayMinutes = 15) {
    if (function_exists('getDbInstance')) {
        $db = getDbInstance();
        $cutoff = date('Y-m-d H:i:s', time() - ($decayMinutes * 60));

        $createTableAndRetry = function() use ($db) {
            $tableName = DATABASE_PREFIX . 'login_attempts';
            $db->rawQuery("CREATE TABLE IF NOT EXISTS `{$tableName}` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `ip_address` varchar(45) NOT NULL,
                `username` varchar(50) NOT NULL,
                `attempted_at` datetime NOT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_ip_time` (`ip_address`, `attempted_at`),
                KEY `idx_user_time` (`username`, `attempted_at`),
                KEY `idx_user_ip_time` (`username`, `ip_address`, `attempted_at`),
                KEY `idx_attempted_at` (`attempted_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        };

        $isTableMissing = function(\Throwable $e, $db) {
            $msg = strtolower($e->getMessage());
            $dbErr = strtolower((string)$db->getLastError());
            return (
                strpos($msg, "doesn't exist") !== false ||
                strpos($msg, "unknown table") !== false ||
                strpos($dbErr, "doesn't exist") !== false ||
                strpos($dbErr, "unknown table") !== false ||
                (method_exists($e, 'getCode') && (int)$e->getCode() === 1146)
            );
        };

        try {
            $ipAttempts = null;
            try {
                // Count attempts by IP
                $db->where('ip_address', $ip);
                $db->where('attempted_at >= ?', [$cutoff]);
                $ipAttempts = $db->getValue('login_attempts', 'count(*)');
            } catch (\Throwable $e) {
                // Catch missing-table exception, create table and retry query
                if ($isTableMissing($e, $db)) {
                    $createTableAndRetry();
                    $db->where('ip_address', $ip);
                    $db->where('attempted_at >= ?', [$cutoff]);
                    $ipAttempts = $db->getValue('login_attempts', 'count(*)');
                } else {
                    throw $e;
                }
            }

            // Retain existing null-result fallback if reachable without throwing
            if ($ipAttempts === null && strpos(strtolower((string)$db->getLastError()), "doesn't exist") !== false) {
                $createTableAndRetry();
                $db->where('ip_address', $ip);
                $db->where('attempted_at >= ?', [$cutoff]);
                $ipAttempts = $db->getValue('login_attempts', 'count(*)');
            }

            $maxIpThreshold = max(15, $maxAttempts * 3);
            if ($ipAttempts !== null && (int)$ipAttempts >= $maxIpThreshold) {
                return false;
            }

            // Count attempts by composite (username, IP) to prevent cross-IP account lockout (SEC-01)
            if (!empty($username)) {
                $db->where('username', $username);
                $db->where('ip_address', $ip);
                $db->where('attempted_at >= ?', [$cutoff]);
                $userAttempts = $db->getValue('login_attempts', 'count(*)');
                if ($userAttempts !== null && (int)$userAttempts >= $maxAttempts) {
                    return false;
                }
            }

            return true;
        } catch (\Throwable $e) {
            error_log('checkLoginRateLimit storage failure: ' . $e->getMessage());
            // Fail closed whenever persistent storage is unavailable
            return false;
        }
    }

    // Fail closed if database service is unavailable
    return false;
}

/**
 * Record an authentication attempt. Returns true on successful insert, false on failure.
 *
 * @param string $username The username attempted.
 * @param string $ip The client IP address.
 * @return bool True if successfully recorded, false on failure.
 */
function recordLoginAttempt($username, $ip) {
    if (!function_exists('getDbInstance')) {
        return false;
    }

    try {
        $db = getDbInstance();
        if (!$db) {
            return false;
        }

        $insertResult = $db->insert('login_attempts', [
            'ip_address' => $ip,
            'username' => (string)$username,
            'attempted_at' => date('Y-m-d H:i:s')
        ]);

        if ($insertResult === false) {
            return false;
        }

        // Periodic cleanup of attempts older than 24 hours
        try {
            if (random_int(1, 20) === 1) {
                $cutoff = date('Y-m-d H:i:s', time() - 86400);
                $db->where('attempted_at < ?', [$cutoff]);
                $db->delete('login_attempts');
            }
        } catch (\Throwable $cleanupEx) {
            error_log('recordLoginAttempt cleanup failure: ' . $cleanupEx->getMessage());
            // Cleanup failure does not change the successful insert result
        }

        return true;
    } catch (\Throwable $e) {
        error_log('recordLoginAttempt storage failure: ' . $e->getMessage());
        return false;
    }
}

/**
 * Clear recorded attempts on successful authentication (SEC-01).
 *
 * Only deletes attempts matching both username AND client IP to prevent an
 * attacker from clearing rate-limit records for other IP addresses.
 *
 * @param string|null $username The authenticated username.
 * @param string|null $ip The requesting client IP address.
 * @return void
 */
function clearLoginAttempts($username, $ip = null) {
    $normUser = (is_string($username) && trim($username) !== '') ? trim($username) : null;
    $normIp = (is_string($ip) && trim($ip) !== '') ? trim($ip) : null;

    if ($normUser === null && $normIp === null) {
        return;
    }

    if (function_exists('getDbInstance')) {
        try {
            $db = getDbInstance();
            if ($normUser !== null && $normIp !== null) {
                $db->where('username', $normUser);
                $db->where('ip_address', $normIp);
                $db->delete('login_attempts');
            } elseif ($normUser !== null) {
                $db->where('username', $normUser);
                $db->delete('login_attempts');
            } elseif ($normIp !== null) {
                $db->where('ip_address', $normIp);
                $db->delete('login_attempts');
            }
        } catch (\Throwable $e) {
            error_log('clearLoginAttempts storage failure: ' . $e->getMessage());
        }
    }
}

/**
 * Safely parse and render static QR code display content without brittle regex tag stripping (SEC-09).
 */
function renderSafeStaticContent($rawContent) {
    if ($rawContent === null || $rawContent === '') {
        return '';
    }

    // Check if stored as JSON
    $decoded = json_decode((string)$rawContent, true);
    if (is_array($decoded)) {
        $html = '';
        foreach ($decoded as $key => $val) {
            $html .= '<strong>' . htmlspecialchars((string)$key, ENT_QUOTES, 'UTF-8') . ':</strong> ' . htmlspecialchars((string)$val, ENT_QUOTES, 'UTF-8') . '<br>';
        }
        return $html;
    }

    if (!class_exists('DOMDocument')) {
        return htmlspecialchars((string)$rawContent, ENT_QUOTES, 'UTF-8');
    }

    $dom = new DOMDocument();
    libxml_use_internal_errors(true);
    // Defense in depth: drop markup declarations (<!DOCTYPE, <!ENTITY, <![CDATA[ ...)
    // and processing instructions from user content before it reaches libxml2.
    $content = preg_replace('/<![^>]*>|<\?.*?(\?>|$)/s', '', (string)$rawContent);
    if ($content === null) {
        return htmlspecialchars((string)$rawContent, ENT_QUOTES, 'UTF-8');
    }
    // Wrap in standard root node and load HTML
    $dom->loadHTML('<?xml encoding="utf-8"?><div>' . $content . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
    libxml_clear_errors();

    $allowedTags = ['strong', 'b', 'br', 'div', 'span', 'p'];
    $allowedClasses = ['row', 'col-sm-4', 'col-sm-6', 'col-sm-12'];

    $cleanNode = function($node, &$cleanNode) use ($allowedTags, $allowedClasses) {
        if ($node->nodeType === XML_ELEMENT_NODE) {
            $tagName = strtolower($node->nodeName);
            if (!in_array($tagName, $allowedTags, true)) {
                // Replace disallowed elements with their safe text content
                $textNode = $node->ownerDocument->createTextNode($node->textContent);
                $node->parentNode->replaceChild($textNode, $node);
                return;
            }

            // Strip all attributes, preserving only strictly whitelisted structural class names
            $class = $node->getAttribute('class');
            while ($node->attributes->length > 0) {
                $node->removeAttribute($node->attributes->item(0)->name);
            }
            if ($class !== '') {
                $classParts = array_filter(explode(' ', $class));
                $safeClasses = array_intersect($classParts, $allowedClasses);
                if (!empty($safeClasses)) {
                    $node->setAttribute('class', implode(' ', $safeClasses));
                }
            }
        }

        // Copy child nodes list as node replacement mutates live list
        $children = [];
        foreach ($node->childNodes as $child) {
            $children[] = $child;
        }
        foreach ($children as $child) {
            $cleanNode($child, $cleanNode);
        }
    };

    $root = $dom->getElementsByTagName('div')->item(0);
    if ($root) {
        $cleanNode($root, $cleanNode);
        $result = '';
        foreach ($root->childNodes as $child) {
            $result .= $dom->saveHTML($child);
        }
        return $result;
    }

    return htmlspecialchars((string)$rawContent, ENT_QUOTES, 'UTF-8');
}

/**
 * Retrieve dynamic application version and release channel information.
 *
 * Channel detection hierarchy:
 * 1. Environment variables: APP_CHANNEL, APP_VERSION, APP_COMMIT
 * 2. version.json file located in BASE_PATH
 * 3. Git metadata inspection if .git repository exists
 * 4. Fallback defaults: LTS / 2.3.0
 *
 * @return array{channel: string, is_nightly: bool, version: string, commit: string, tag: string}
 */
function getAppVersionInfo(): array {
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }

    $channel = getenv('APP_CHANNEL') ?: '';
    $version = getenv('APP_VERSION') ?: '';
    $commit  = getenv('APP_COMMIT') ?: '';

    // 1. Try reading from version.json if available
    $basePath = defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__);
    $versionFile = $basePath . '/version.json';
    if (file_exists($versionFile)) {
        $json = @json_decode(file_get_contents($versionFile), true);
        if (is_array($json)) {
            if ($channel === '' && !empty($json['channel'])) {
                $channel = (string)$json['channel'];
            }
            if ($version === '' && !empty($json['version'])) {
                $version = (string)$json['version'];
            }
            if ($commit === '' && !empty($json['commit'])) {
                $commit = (string)$json['commit'];
            }
        }
    }

    // 2. Git inspection fallback when running in a live development git working tree
    $isDevEnv = defined('TYPE') && in_array(strtolower(TYPE), ['dev', 'development', 'debug'], true);
    if ($isDevEnv && ($commit === '' || $channel === '' || $version === '') && function_exists('shell_exec') && is_dir($basePath . '/../.git')) {
        $repoRoot = realpath($basePath . '/..');
        if ($repoRoot) {
            // Check if current HEAD matches an exact release tag
            if ($version === '' || $channel === '') {
                $tagOutput = @shell_exec('git -C ' . escapeshellarg($repoRoot) . ' describe --tags --exact-match 2>/dev/null');
                if (is_string($tagOutput) && trim($tagOutput) !== '') {
                    if ($version === '') {
                        $version = ltrim(trim($tagOutput), 'v');
                    }
                    if ($channel === '') {
                        $channel = 'LTS';
                    }
                }
            }

            // Get current short commit
            if ($commit === '') {
                $commitOutput = @shell_exec('git -C ' . escapeshellarg($repoRoot) . ' rev-parse --short HEAD 2>/dev/null');
                if (is_string($commitOutput) && trim($commitOutput) !== '') {
                    $commit = trim($commitOutput);
                }
            }
        }
    }

    // 3. Fallbacks and normalization
    if ($commit === '' && $version !== '' && preg_match('/^[0-9a-f]{7,40}$/i', $version)) {
        $commit = substr($version, 0, 7);
    }

    // Determine channel
    $isNightly = false;
    if (strcasecmp($channel, 'nightly') === 0 || stripos($version, 'nightly') !== false) {
        $isNightly = true;
        $channel = 'Nightly';
    } elseif (strcasecmp($channel, 'lts') === 0 || ($version !== '' && preg_match('/^\d+\.\d+(\.\d+)?/', $version))) {
        $isNightly = false;
        $channel = 'LTS';
    } else {
        // If we have a commit hash without an LTS semver version, it's Nightly
        if ($commit !== '' && ($version === '' || $version === $commit)) {
            $isNightly = true;
            $channel = 'Nightly';
        } else {
            $isNightly = false;
            $channel = 'LTS';
        }
    }

    if ($isNightly) {
        if ($commit === '' && $version !== '') {
            $commit = $version;
        }
        $tag = $commit !== '' ? $commit : 'nightly';
    } else {
        if ($version === '') {
            $version = '2.3.0';
        }
        $tag = $version;
    }

    $cached = [
        'channel'    => $channel,
        'is_nightly' => $isNightly,
        'version'    => $version,
        'commit'     => $commit,
        'tag'        => $tag,
    ];

    return $cached;
}

/**
 * Return a per-request cryptographic nonce for Content-Security-Policy script tags.
 */
function cspNonce(): string {
    static $nonce = null;
    if ($nonce === null) {
        $nonce = base64_encode(random_bytes(16));
    }
    return $nonce;
}

/**
 * Generate a unique per-instance ID suffix for reusable form fragments.
 *
 * Extends the $optUid pattern so repeated form partials never emit duplicate IDs.
 *
 * @param string $prefix Prefix for the generated identifier.
 * @return string Unique identifier string safe for HTML id attributes.
 */
function formUniqueUid(string $prefix = 'opt'): string {
    $safePrefix = preg_replace('/[^A-Za-z0-9_-]/', '_', $prefix);
    if ($safePrefix === null || $safePrefix === '') {
        $safePrefix = 'opt';
    }
    return $safePrefix . '_' . bin2hex(random_bytes(4));
}

/**
 * Build a deterministic, scoped HTML id attribute for a form control.
 *
 * @param string $scope Form or tab scope (e.g. 'wifi', 'vcard', 'twofa').
 * @param string $field Field name within the scope (e.g. 'ssid', 'email').
 * @return string Scoped HTML id attribute value.
 */
function formScopedId(string $scope, string $field): string {
    $raw = $scope . '_' . $field;
    $sanitized = preg_replace('/[^A-Za-z0-9_-]/', '_', $raw);
    return $sanitized !== null ? $sanitized : $raw;
}

/**
 * Render an opening <form> tag and hidden CSRF token for a static QR sub-form.
 *
 * Emits a unique id="static_form_<type>" and shared .static-qr-form class so all
 * 22 static tabs can coexist in the same DOM without duplicate IDs while jQuery
 * Validation binds to every form.
 *
 * @param string $type Static QR type slug (e.g. 'text', 'wifi', '2fa').
 * @return string HTML markup for the opening <form> tag and CSRF input.
 */
function renderStaticQrFormOpen(string $type): string {
    $safeType = preg_replace('/[^A-Za-z0-9_-]/', '_', $type);
    if ($safeType === null || $safeType === '') {
        $safeType = 'custom';
    }
    $formId = 'static_form_' . $safeType;
    $action = 'static_qrcode.php?type=' . rawurlencode($type);
    $csrfToken = htmlspecialchars((string)getCsrfToken(), ENT_QUOTES, 'UTF-8');

    return '<form class="form static-qr-form" action="' . htmlspecialchars($action, ENT_QUOTES, 'UTF-8') . '" method="post" id="' . htmlspecialchars($formId, ENT_QUOTES, 'UTF-8') . '" enctype="multipart/form-data">' . "\n"
        . '    <input type="hidden" name="csrf_token" value="' . $csrfToken . '"/>';
}

/**
 * Render a concise required-fields legend explaining the '*' marker convention
 * per WCAG 2.2 SC 3.3.2 (Labels or Instructions) and Technique G131.
 *
 * @param string $class Optional additional CSS classes.
 * @return string HTML markup for the required-fields legend.
 */
function renderRequiredFieldsLegend(string $class = ''): string {
    $classes = ['form-text', 'text-muted', 'small', 'mb-3'];
    $trimmed = trim($class);
    if ($trimmed !== '') {
        $classes[] = htmlspecialchars($trimmed, ENT_QUOTES, 'UTF-8');
    }

    return '<p class="' . implode(' ', $classes) . '">Fields marked with <span aria-hidden="true">*</span><span class="sr-only">an asterisk</span> are required.</p>';
}

/**
 * Render an explicit <label for="..."> element per WCAG 2.2 Technique H44.
 *
 * @param string $forId The target control's HTML id attribute.
 * @param string $labelText Visible (or .sr-only) label text.
 * @param string $class Optional CSS class attribute.
 * @param bool $allowHtml Whether $labelText already contains safe HTML markup.
 * @param bool $required Whether to append an aria-hidden visual '*' marker.
 * @return string HTML markup for the <label> element.
 */
function renderFormLabel(string $forId, string $labelText, string $class = '', bool $allowHtml = false, bool $required = false): string {
    $forAttr = htmlspecialchars($forId, ENT_QUOTES, 'UTF-8');
    $classAttr = $class !== '' ? ' class="' . htmlspecialchars($class, ENT_QUOTES, 'UTF-8') . '"' : '';
    $content = $allowHtml ? $labelText : htmlspecialchars($labelText, ENT_QUOTES, 'UTF-8');
    if ($required) {
        $content .= ' <span aria-hidden="true">*</span>';
    }

    return '<label' . $classAttr . ' for="' . $forAttr . '">' . $content . '</label>';
}

/**
 * Return the allowlist of WCAG 2.2 Input Purposes autocomplete tokens.
 *
 * @see https://www.w3.org/TR/WCAG22/#input-purposes
 * @return array<int, string>
 */
function getWcagAutocompleteTokens(): array {
    return [
        'name',
        'honorific-prefix',
        'given-name',
        'additional-name',
        'family-name',
        'honorific-suffix',
        'nickname',
        'organization-title',
        'username',
        'new-password',
        'current-password',
        'organization',
        'street-address',
        'address-line1',
        'address-line2',
        'address-line3',
        'address-level4',
        'address-level3',
        'address-level2',
        'address-level1',
        'country',
        'country-name',
        'postal-code',
        'cc-name',
        'cc-given-name',
        'cc-additional-name',
        'cc-family-name',
        'cc-number',
        'cc-exp',
        'cc-exp-month',
        'cc-exp-year',
        'cc-csc',
        'cc-type',
        'transaction-currency',
        'transaction-amount',
        'language',
        'bday',
        'bday-day',
        'bday-month',
        'bday-year',
        'sex',
        'url',
        'photo',
        'tel',
        'tel-country-code',
        'tel-national',
        'tel-area-code',
        'tel-local',
        'tel-local-prefix',
        'tel-local-suffix',
        'tel-extension',
        'email',
        'impp',
    ];
}

/**
 * Validate and normalize a WCAG 2.2 / HTML autofill autocomplete attribute value.
 *
 * Supports optional `section-*`, optional `shipping`/`billing`, optional contact
 * type modifier (`home`, `work`, `mobile`, `fax`, `pager`) for contact fields,
 * and a required final token from getWcagAutocompleteTokens().
 *
 * @param string $autocomplete Raw autocomplete token sequence.
 * @return string Normalized autocomplete attribute value.
 * @throws InvalidArgumentException If the token sequence is not valid per WCAG 2.2.
 */
function validateWcagAutocomplete(string $autocomplete): string {
    $trimmed = trim($autocomplete);
    if ($trimmed === '') {
        throw new InvalidArgumentException('Autocomplete token must not be empty.');
    }

    $parts = preg_split('/\s+/', strtolower($trimmed));
    if (!is_array($parts) || count($parts) === 0) {
        throw new InvalidArgumentException('Invalid autocomplete token.');
    }

    $index = 0;
    $count = count($parts);

    if ($index < $count && strpos($parts[$index], 'section-') === 0) {
        if (!preg_match('/^section-[a-z0-9_-]+$/', $parts[$index])) {
            throw new InvalidArgumentException('Invalid autocomplete section token: ' . $parts[$index]);
        }
        $index++;
    }

    if ($index < $count && in_array($parts[$index], ['shipping', 'billing'], true)) {
        $index++;
    }

    $contactModifiers = ['home', 'work', 'mobile', 'fax', 'pager'];
    $hasContactModifier = false;
    if ($index < $count && in_array($parts[$index], $contactModifiers, true)) {
        $hasContactModifier = true;
        $index++;
    }

    if ($index !== $count - 1) {
        throw new InvalidArgumentException('Invalid autocomplete token sequence: ' . $autocomplete);
    }

    $fieldToken = $parts[$index];
    $allowedTokens = getWcagAutocompleteTokens();
    if (!in_array($fieldToken, $allowedTokens, true)) {
        throw new InvalidArgumentException('Unsupported WCAG 2.2 autocomplete token: ' . $fieldToken);
    }

    if ($hasContactModifier) {
        $contactTokens = [
            'tel',
            'tel-country-code',
            'tel-national',
            'tel-area-code',
            'tel-local',
            'tel-local-prefix',
            'tel-local-suffix',
            'tel-extension',
            'email',
            'impp',
        ];
        if (!in_array($fieldToken, $contactTokens, true)) {
            throw new InvalidArgumentException('Contact modifier is only valid for contact autocomplete tokens: ' . $autocomplete);
        }
    }

    return implode(' ', $parts);
}

/**
 * Render an accessible labeled <input> with optional Bootstrap input-group addons
 * and validated WCAG 2.2 autocomplete attribute per Techniques H44 and H98.
 *
 * @param string $scope Form or tab scope (e.g. 'vcard', 'mecard', 'telegram').
 * @param string $field Field slug used for default id and name attributes.
 * @param string $labelText Visible label text.
 * @param array{
 *     type?: string,
 *     id?: string,
 *     name?: string,
 *     value?: string|null,
 *     placeholder?: string|null,
 *     class?: string,
 *     autocomplete?: string|null,
 *     required?: bool,
 *     maxlength?: int|string|null,
 *     pattern?: string|null,
 *     title?: string|null,
 *     prepend?: string|null,
 *     prepend_html?: bool,
 *     append?: string|null,
 *     append_html?: bool,
 *     label_class?: string,
 *     label_allow_html?: bool
 * } $options Rendering options.
 * @return string HTML markup for the <label> and <input> (or .input-group).
 */
function renderFormInput(string $scope, string $field, string $labelText, array $options = []): string {
    $id = isset($options['id']) && $options['id'] !== ''
        ? (string)$options['id']
        : formScopedId($scope, $field);
    $name = isset($options['name']) && $options['name'] !== ''
        ? (string)$options['name']
        : $field;
    $type = isset($options['type']) && $options['type'] !== ''
        ? (string)$options['type']
        : 'text';
    $class = isset($options['class'])
        ? (string)$options['class']
        : 'form-control';
    $labelClass = isset($options['label_class']) ? (string)$options['label_class'] : '';
    $labelAllowHtml = !empty($options['label_allow_html']);

    $fieldErrors = getActiveFieldErrors();
    $errorKey = isset($fieldErrors[$name]) ? $name : (isset($fieldErrors[$id]) ? $id : $name);
    $hasError = isset($fieldErrors[$errorKey]) && trim((string)$fieldErrors[$errorKey]) !== '';
    if ($hasError && strpos(' ' . $class . ' ', ' is-invalid ') === false) {
        $class = trim($class . ' is-invalid');
    }

    $attrs = [
        'type="' . htmlspecialchars($type, ENT_QUOTES, 'UTF-8') . '"',
        'id="' . htmlspecialchars($id, ENT_QUOTES, 'UTF-8') . '"',
        'name="' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '"',
    ];

    $valueToRender = null;
    if (strtolower($type) !== 'password') {
        $oldInput = activeFormRecovery()['old_input'];
        if (array_key_exists($name, $oldInput)) {
            $valueToRender = (string)$oldInput[$name];
        } elseif (array_key_exists('value', $options) && $options['value'] !== null) {
            $valueToRender = (string)$options['value'];
        }
    } elseif (array_key_exists('value', $options) && $options['value'] !== null) {
        $valueToRender = (string)$options['value'];
    }

    if ($valueToRender !== null) {
        $attrs[] = 'value="' . htmlspecialchars($valueToRender, ENT_QUOTES, 'UTF-8') . '"';
    }

    if (array_key_exists('placeholder', $options) && $options['placeholder'] !== null) {
        $attrs[] = 'placeholder="' . htmlspecialchars((string)$options['placeholder'], ENT_QUOTES, 'UTF-8') . '"';
    }

    if ($class !== '') {
        $attrs[] = 'class="' . htmlspecialchars($class, ENT_QUOTES, 'UTF-8') . '"';
    }

    if (isset($options['autocomplete']) && $options['autocomplete'] !== '') {
        $validatedAutocomplete = validateWcagAutocomplete((string)$options['autocomplete']);
        $attrs[] = 'autocomplete="' . htmlspecialchars($validatedAutocomplete, ENT_QUOTES, 'UTF-8') . '"';
    }

    if (isset($options['maxlength']) && $options['maxlength'] !== '') {
        $attrs[] = 'maxlength="' . htmlspecialchars((string)$options['maxlength'], ENT_QUOTES, 'UTF-8') . '"';
    }

    $isRequired = !empty($options['required']);
    if ($isRequired) {
        $attrs[] = 'required="required"';
        $attrs[] = 'aria-required="true"';
        $labelText = preg_replace('/\s*\*$/', '', $labelText);
    }

    if (isset($options['pattern']) && $options['pattern'] !== '') {
        $attrs[] = 'pattern="' . htmlspecialchars((string)$options['pattern'], ENT_QUOTES, 'UTF-8') . '"';
    }

    if (isset($options['title']) && $options['title'] !== '') {
        $attrs[] = 'title="' . htmlspecialchars((string)$options['title'], ENT_QUOTES, 'UTF-8') . '"';
    }

    $validationAttrs = trim(renderFieldValidationAttrs($id, $fieldErrors, $errorKey));
    if ($validationAttrs !== '') {
        $attrs[] = $validationAttrs;
    }

    $inputHtml = '<input ' . implode(' ', $attrs) . '>';

    $hasPrepend = isset($options['prepend']) && $options['prepend'] !== '';
    $hasAppend = isset($options['append']) && $options['append'] !== '';

    if ($hasPrepend || $hasAppend) {
        $groupHtml = '<div class="input-group">' . "\n";
        if ($hasPrepend) {
            $prependContent = !empty($options['prepend_html'])
                ? (string)$options['prepend']
                : htmlspecialchars((string)$options['prepend'], ENT_QUOTES, 'UTF-8');
            $groupHtml .= '    <div class="input-group-prepend">' . "\n"
                . '        <span class="input-group-text">' . $prependContent . '</span>' . "\n"
                . '    </div>' . "\n";
        }
        $groupHtml .= '    ' . $inputHtml . "\n";
        if ($hasAppend) {
            $appendContent = !empty($options['append_html'])
                ? (string)$options['append']
                : htmlspecialchars((string)$options['append'], ENT_QUOTES, 'UTF-8');
            $groupHtml .= '    <div class="input-group-append">' . "\n"
                . '        <span class="input-group-text">' . $appendContent . '</span>' . "\n"
                . '    </div>' . "\n";
        }
        $groupHtml .= '</div>';
        $controlHtml = $groupHtml;
    } else {
        $controlHtml = $inputHtml;
    }

    $feedbackHtml = renderFieldErrorFeedback($id, $fieldErrors, $errorKey);
    return renderFormLabel($id, $labelText, $labelClass, $labelAllowHtml, $isRequired) . "\n" . $controlHtml . ($feedbackHtml !== '' ? "\n" . $feedbackHtml : '');
}

/**
 * Render the shared country code <select> and national phone number <input>
 * field pair for Phone, SMS, and WhatsApp static QR forms.
 *
 * The country_code <select> intentionally renders empty with
 * data-country-code-select="1" so it is lazily populated from
 * <template id="country-code-options"> when the tab is activated.
 *
 * @param string $scope Form or tab scope ('phone', 'sms', 'whatsapp').
 * @param array{
 *     col_class?: string,
 *     country_label?: string,
 *     phone_label?: string
 * } $options Optional rendering overrides.
 * @return string HTML markup for the two-column phone field pair.
 */
function renderPhoneFieldPair(string $scope, array $options = []): string {
    $colClass = isset($options['col_class']) && $options['col_class'] !== ''
        ? (string)$options['col_class']
        : 'col-6 col-md-3';
    $countryLabel = isset($options['country_label']) && $options['country_label'] !== ''
        ? preg_replace('/\s*\*$/', '', (string)$options['country_label'])
        : 'Country Code';
    $phoneLabel = isset($options['phone_label']) && $options['phone_label'] !== ''
        ? preg_replace('/\s*\*$/', '', (string)$options['phone_label'])
        : 'Phone number';

    $escapedColClass = htmlspecialchars($colClass, ENT_QUOTES, 'UTF-8');
    $countryCodeId = formScopedId($scope, 'country_code');
    $countryAutocomplete = validateWcagAutocomplete('tel-country-code');
    $selectedCountryCode = oldInputValue('country_code', '');
    $selectedCountryAttr = $selectedCountryCode !== ''
        ? ' data-selected-value="' . htmlspecialchars($selectedCountryCode, ENT_QUOTES, 'UTF-8') . '"'
        : '';
    $fallbackCountryOption = $selectedCountryCode !== ''
        ? '<option value="' . htmlspecialchars($selectedCountryCode, ENT_QUOTES, 'UTF-8') . '" selected>' . htmlspecialchars($selectedCountryCode, ENT_QUOTES, 'UTF-8') . '</option>'
        : '';

    $countryColumn = '<div class="' . $escapedColClass . '">' . "\n"
        . '    <div class="form-group">' . "\n"
        . '        ' . renderFormLabel($countryCodeId, $countryLabel, '', false, true) . "\n"
        . '        <select id="' . htmlspecialchars($countryCodeId, ENT_QUOTES, 'UTF-8') . '" name="country_code" class="form-control" data-country-code-select="1"' . $selectedCountryAttr . ' autocomplete="' . htmlspecialchars($countryAutocomplete, ENT_QUOTES, 'UTF-8') . '" required="required" aria-required="true">' . $fallbackCountryOption . '</select>' . "\n"
        . '    </div>' . "\n"
        . '</div>';

    $phoneControl = renderFormInput($scope, 'phone_number', $phoneLabel, [
        'type' => 'tel',
        'value' => '',
        'placeholder' => '',
        'autocomplete' => 'tel-national',
        'required' => true,
    ]);

    $phoneColumn = '<div class="' . $escapedColClass . '">' . "\n"
        . '    <div class="form-group">' . "\n"
        . '        ' . str_replace("\n", "\n        ", $phoneControl) . "\n"
        . '    </div>' . "\n"
        . '</div>';

    return $countryColumn . "\n" . $phoneColumn;
}

/**
 * Render an accessible radio button group wrapped in <fieldset> and <legend>
 * per WCAG 2.2 Techniques H71 and H44.
 *
 * @param string $legendText Group legend text.
 * @param string $name Shared radio input name attribute.
 * @param array<int, array{value: string, label: string, id?: string}> $options Radio options.
 * @param string|null $selectedValue Currently selected option value, if any.
 * @param array{inline?: bool, required?: bool, group_class?: string} $config Display options.
 * @return string HTML markup for the <fieldset> radio group.
 */
function renderRadioGroup(string $legendText, string $name, array $options, ?string $selectedValue = null, array $config = []): string {
    $inline = !empty($config['inline']);
    $required = !empty($config['required']);
    $groupClass = isset($config['group_class']) ? (string)$config['group_class'] : 'form-group';

    $legendContent = htmlspecialchars($legendText, ENT_QUOTES, 'UTF-8');
    if ($required && substr(rtrim($legendText), -1) !== '*') {
        $legendContent .= ' <span aria-hidden="true">*</span>';
    }
    $html = '<fieldset class="border-0 p-0 m-0">' . "\n";
    $html .= '    <legend class="col-form-label font-weight-bold p-0 mb-2" style="font-size: 1rem;">'
        . $legendContent
        . '</legend>' . "\n";
    $html .= '    <div class="' . htmlspecialchars($groupClass, ENT_QUOTES, 'UTF-8') . '">' . "\n";

    $wrapperClass = $inline ? 'form-check form-check-inline' : 'form-check';
    $escapedName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
    $fieldErrors = getActiveFieldErrors();
    $hasError = isset($fieldErrors[$name]) && trim((string)$fieldErrors[$name]) !== '';
    $inputInvalidClass = $hasError ? ' is-invalid' : '';
    $validationAttrs = renderFieldValidationAttrs($name, $fieldErrors, $name);

    foreach ($options as $option) {
        $val = (string)($option['value'] ?? '');
        $label = (string)($option['label'] ?? '');
        $id = isset($option['id']) && $option['id'] !== ''
            ? (string)$option['id']
            : formScopedId($name, $val);

        $checkedAttr = ($selectedValue !== null && (string)$selectedValue === $val) ? ' checked' : '';
        $requiredAttr = $required ? ' required="required" aria-required="true"' : '';

        $html .= '        <div class="' . $wrapperClass . '">' . "\n";
        $html .= '            <input class="form-check-input' . $inputInvalidClass . '" type="radio" name="' . $escapedName . '" value="'
            . htmlspecialchars($val, ENT_QUOTES, 'UTF-8') . '" id="'
            . htmlspecialchars($id, ENT_QUOTES, 'UTF-8') . '"' . $checkedAttr . $requiredAttr . $validationAttrs . '/>' . "\n";
        $html .= '            <label class="form-check-label" for="' . htmlspecialchars($id, ENT_QUOTES, 'UTF-8') . '">'
            . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</label>' . "\n";
        $html .= '        </div>' . "\n";
    }

    $feedbackHtml = renderFieldErrorFeedback($name, $fieldErrors, $name);
    if ($feedbackHtml !== '') {
        $html .= '        ' . $feedbackHtml . "\n";
    }

    $html .= '    </div>' . "\n";
    $html .= '</fieldset>';

    return $html;
}

/**
 * Render the shared Owner <select name="id_owner"> control for superusers,
 * or the hidden id_owner input for standard users.
 *
 * @param array{
 *     id?: string,
 *     selected?: int|null,
 *     empty_label?: string,
 *     users?: array<int, array<string, mixed>>|null,
 *     col_class?: string,
 *     label?: string,
 *     required?: bool,
 *     is_super?: bool,
 *     fallback_user_id?: int,
 *     preserve_unavailable?: bool
 * } $options Rendering options.
 * @return string HTML markup for the owner select or hidden input.
 */
function renderOwnerSelect(array $options = []): string {
    $isSuper = array_key_exists('is_super', $options)
        ? (bool)$options['is_super']
        : (isset($_SESSION['type']) && $_SESSION['type'] === 'super');

    if (!$isSuper) {
        $fallbackUserId = array_key_exists('fallback_user_id', $options)
            ? (int)$options['fallback_user_id']
            : (int)($_SESSION['user_id'] ?? 0);
        return '<input type="hidden" name="id_owner" value="' . $fallbackUserId . '"/>';
    }

    $id = isset($options['id']) && $options['id'] !== '' ? (string)$options['id'] : 'id_owner';
    $selectedId = isset($options['selected']) && $options['selected'] !== '' && $options['selected'] !== null
        ? (int)$options['selected']
        : null;
    if ($selectedId === 0) {
        $selectedId = null;
    }
    $emptyLabel = isset($options['empty_label']) ? (string)$options['empty_label'] : 'Unassigned (superuser only)';
    $colClass = isset($options['col_class']) ? (string)$options['col_class'] : 'col-sm-4';
    $required = !empty($options['required']);
    $label = isset($options['label']) ? (string)$options['label'] : 'Owner';
    $preserveUnavailable = array_key_exists('preserve_unavailable', $options) ? (bool)$options['preserve_unavailable'] : true;

    $users = $options['users'] ?? null;
    if ($users === null) {
        if (!class_exists('Users')) {
            require_once BASE_PATH . '/lib/Users/Users.php';
        }
        $users_instance = new Users();
        $users = $users_instance->getAllUsers();
    }

    $escapedId = htmlspecialchars($id, ENT_QUOTES, 'UTF-8');
    $requiredAttr = $required ? ' required="required" aria-required="true"' : '';
    $html = '<div class="' . htmlspecialchars($colClass, ENT_QUOTES, 'UTF-8') . '">' . "\n";
    $html .= '    <div class="form-group">' . "\n";
    $html .= '        ' . renderFormLabel($id, $label, '', false, $required) . "\n";
    $html .= '        <select name="id_owner" id="' . $escapedId . '" class="form-control"' . $requiredAttr . '>' . "\n";
    $html .= '            <option value=""' . ($selectedId === null ? ' selected' : '') . '>'
        . htmlspecialchars($emptyLabel, ENT_QUOTES, 'UTF-8') . '</option>' . "\n";

    $ownerFound = false;
    if (is_array($users)) {
        foreach ($users as $user) {
            $uid = (int)($user['id'] ?? 0);
            $isMatch = ($selectedId !== null && $uid === $selectedId);
            if ($isMatch) {
                $ownerFound = true;
            }
            $selectedAttr = $isMatch ? ' selected' : '';
            $html .= '            <option value="' . $uid . '"' . $selectedAttr . '>'
                . htmlspecialchars((string)($user['username'] ?? ''), ENT_QUOTES, 'UTF-8') . '</option>' . "\n";
        }
    }

    if ($preserveUnavailable && $selectedId !== null && !$ownerFound) {
        $html .= '            <option value="' . $selectedId . '" selected>Current Owner (ID: '
            . $selectedId . ' - unavailable)</option>' . "\n";
    }

    $html .= '        </select>' . "\n";
    $html .= '    </div>' . "\n";
    $html .= '</div>';

    return $html;
}

/**
 * Render accessible table row action controls (Edit link, Delete button, optional Download link).
 *
 * Uses native <button type="button"> for modal-triggering Delete actions, contextual .sr-only
 * labels incorporating record name/username and ID, and aria-hidden="true" on decorative icons.
 *
 * @param array{
 *     id: int|string,
 *     entity: string,
 *     label?: string|null,
 *     edit_url: string,
 *     download_url?: string|null
 * } $config Action configuration for a single table row.
 * @return string HTML markup for the row action controls.
 */
function renderTableRowActions(array $config): string {
    $id = (int)($config['id'] ?? 0);
    $entity = trim((string)($config['entity'] ?? 'record'));
    $label = trim((string)($config['label'] ?? ''));

    $context = $label !== ''
        ? sprintf('%s %s (ID %d)', $entity, $label, $id)
        : sprintf('%s ID %d', $entity, $id);

    $editUrl = htmlspecialchars((string)($config['edit_url'] ?? ''), ENT_QUOTES, 'UTF-8');
    $editLabel = htmlspecialchars('Edit ' . $context, ENT_QUOTES, 'UTF-8');
    $deleteLabel = htmlspecialchars('Delete ' . $context, ENT_QUOTES, 'UTF-8');

    $html = '<a href="' . $editUrl . '" class="btn btn-primary">'
        . '<i class="fas fa-edit" aria-hidden="true"></i>'
        . '<span class="sr-only">' . $editLabel . '</span>'
        . '</a> ';

    $html .= '<button type="button" class="btn btn-danger delete_btn" '
        . 'data-toggle="modal" data-target="#delete-modal" '
        . 'data-del_id="' . $id . '">'
        . '<i class="fas fa-trash" aria-hidden="true"></i>'
        . '<span class="sr-only">' . $deleteLabel . '</span>'
        . '</button>';

    if (!empty($config['download_url'])) {
        $downloadUrl = htmlspecialchars((string)$config['download_url'], ENT_QUOTES, 'UTF-8');
        $downloadLabel = htmlspecialchars('Download ' . $context, ENT_QUOTES, 'UTF-8');
        $html .= ' <a href="' . $downloadUrl . '" class="btn btn-primary" download>'
            . '<i class="fa fa-download" aria-hidden="true"></i>'
            . '<span class="sr-only">' . $downloadLabel . '</span>'
            . '</a>';
    }

    return $html;
}

/**
 * Render an accessible table <caption> and <thead> with mandatory scope="col" on all header cells
 * per WCAG 2.2 SC 1.3.1 (Techniques H39, H63, G115).
 *
 * Each column entry in $columns may be either:
 * - string: plain text header label (HTML-escaped)
 * - array: [
 *     'label' => string,        // Header text or HTML content
 *     'allow_html' => bool,     // Optional: true when 'label' contains safe HTML (default: false)
 *     'width' => string,        // Optional: HTML width attribute (e.g. '5%')
 *     'class' => string,        // Optional: CSS class attribute
 *   ]
 *
 * @param string $caption Descriptive table caption text (HTML-escaped).
 * @param array<int, string|array{label: string, allow_html?: bool, width?: string, class?: string}> $columns Column definitions.
 * @param array{caption_class?: string} $options Optional settings (default caption_class: 'sr-only').
 * @return string HTML markup for <caption> and <thead>.
 */
function renderAccessibleTableHeader(string $caption, array $columns, array $options = []): string {
    $captionClass = array_key_exists('caption_class', $options)
        ? trim((string)$options['caption_class'])
        : 'sr-only';
    $captionClassAttr = $captionClass !== ''
        ? ' class="' . htmlspecialchars($captionClass, ENT_QUOTES, 'UTF-8') . '"'
        : '';

    $html = '<caption' . $captionClassAttr . '>'
        . htmlspecialchars($caption, ENT_QUOTES, 'UTF-8')
        . '</caption>' . "\n";
    $html .= '        <thead>' . "\n";
    $html .= '            <tr>' . "\n";

    foreach ($columns as $column) {
        $label = '';
        $allowHtml = false;
        $widthAttr = '';
        $classAttr = '';

        if (is_array($column)) {
            $label = (string)($column['label'] ?? '');
            $allowHtml = !empty($column['allow_html']);
            if (isset($column['width']) && trim((string)$column['width']) !== '') {
                $widthAttr = ' width="' . htmlspecialchars(trim((string)$column['width']), ENT_QUOTES, 'UTF-8') . '"';
            }
            if (isset($column['class']) && trim((string)$column['class']) !== '') {
                $classAttr = ' class="' . htmlspecialchars(trim((string)$column['class']), ENT_QUOTES, 'UTF-8') . '"';
            }
        } else {
            $label = (string)$column;
        }

        $content = $allowHtml ? $label : htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
        $html .= '                <th scope="col"' . $widthAttr . $classAttr . '>' . $content . '</th>' . "\n";
    }

    $html .= '            </tr>' . "\n";
    $html .= '        </thead>';

    return $html;
}

/**
 * Render an accessible Bootstrap 4 alert banner (WCAG 2.2 SC 4.1.2 & 4.1.3).
 *
 * Maps alert severity to ARIA live-region roles:
 * - danger / error -> role="alert" (ARIA19)
 * - success / info / warning -> role="status" aria-atomic="true" (ARIA22)
 *
 * @param string       $type    Alert severity: 'danger', 'error', 'success', 'info', or 'warning'.
 * @param string|array $message Message string or list of message strings (each HTML-escaped).
 * @param array        $options Optional settings:
 *                              - 'dismissible' (bool): Render accessible close button (default: true).
 *                              - 'title' (string): Optional bold prefix label (HTML-escaped).
 *                              - 'icon' (string): Optional Font Awesome class list (marked aria-hidden="true").
 *                              - 'class' (string): Optional extra CSS classes for the alert container.
 * @return string HTML markup for the alert banner.
 */
function renderAlert(string $type, $message, array $options = []): string {
    $normalizedType = strtolower(trim($type));
    if ($normalizedType === 'error') {
        $normalizedType = 'danger';
    }
    if (!in_array($normalizedType, ['danger', 'success', 'info', 'warning'], true)) {
        $normalizedType = 'info';
    }

    $dismissible = array_key_exists('dismissible', $options) ? (bool)$options['dismissible'] : true;

    $classes = ['alert', 'alert-' . $normalizedType];
    if ($dismissible) {
        $classes[] = 'alert-dismissible';
    }
    if (!empty($options['class']) && is_string($options['class'])) {
        $extraClass = trim($options['class']);
        if ($extraClass !== '') {
            $classes[] = htmlspecialchars($extraClass, ENT_QUOTES, 'UTF-8');
        }
    }

    $ariaAttrs = ($normalizedType === 'danger')
        ? 'role="alert"'
        : 'role="status" aria-atomic="true"';

    $html = '<div class="' . implode(' ', $classes) . '" ' . $ariaAttrs . '>';

    if ($dismissible) {
        $html .= '<button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>';
    }

    if (!empty($options['icon']) && is_string($options['icon'])) {
        $iconClass = htmlspecialchars(trim($options['icon']), ENT_QUOTES, 'UTF-8');
        if ($iconClass !== '') {
            $html .= '<i class="' . $iconClass . '" aria-hidden="true"></i> ';
        }
    }

    if (isset($options['title']) && (string)$options['title'] !== '') {
        $html .= '<strong>' . htmlspecialchars((string)$options['title'], ENT_QUOTES, 'UTF-8') . '</strong> ';
    }

    if (is_array($message)) {
        if (!empty($message)) {
            $html .= '<ul class="mb-0 pl-3">';
            foreach ($message as $item) {
                $html .= '<li>' . htmlspecialchars((string)$item, ENT_QUOTES, 'UTF-8') . '</li>';
            }
            $html .= '</ul>';
        }
    } else {
        $html .= htmlspecialchars((string)$message, ENT_QUOTES, 'UTF-8');
    }

    $html .= '</div>';

    return $html;
}

/**
 * Render a persistent ARIA live-region container for dynamic client-side alerts.
 *
 * Kept mounted in the DOM without display:none so assistive technologies detect
 * DOM mutations reliably (WCAG 2.2 SC 4.1.3, avoids F103).
 *
 * @param string $id    Element ID attribute (default: 'err-msg').
 * @param string $role  ARIA live-region role: 'alert' or 'status' (default: 'alert').
 * @param string $class Optional additional CSS class names.
 * @return string HTML markup for the empty live-region container.
 */
function renderLiveAlertContainer(string $id = 'err-msg', string $role = 'alert', string $class = ''): string {
    $safeId = htmlspecialchars($id, ENT_QUOTES, 'UTF-8');
    $safeRole = in_array($role, ['alert', 'status'], true) ? $role : 'alert';
    $trimmedClass = trim($class);
    $classAttr = ($trimmedClass !== '')
        ? ' class="' . htmlspecialchars($trimmedClass, ENT_QUOTES, 'UTF-8') . '"'
        : '';

    return '<div id="' . $safeId . '"' . $classAttr . ' role="' . $safeRole . '" aria-atomic="true"></div>';
}

/**
 * Render ARIA validation attributes (aria-invalid and aria-describedby) for a form control
 * when server-side field validation fails (WCAG 2.2 SC 3.3.1, ARIA21).
 *
 * @param string               $fieldId          HTML id of the form control.
 * @param array<string,string> $fieldErrors      Map of field key => error message.
 * @param string|null          $fieldKey         Key in $fieldErrors (defaults to $fieldId).
 * @param array<int,string>    $extraDescribedBy Additional element IDs to include in aria-describedby.
 * @return string Space-prefixed HTML attribute string, or empty string if none apply.
 */
function renderFieldValidationAttrs(string $fieldId, array $fieldErrors, ?string $fieldKey = null, array $extraDescribedBy = []): string {
    $key = ($fieldKey !== null && $fieldKey !== '') ? $fieldKey : $fieldId;
    $hasError = isset($fieldErrors[$key]) && trim((string)$fieldErrors[$key]) !== '';

    $describedBy = [];
    foreach ($extraDescribedBy as $idToken) {
        $trimmed = trim((string)$idToken);
        if ($trimmed !== '') {
            $describedBy[] = $trimmed;
        }
    }

    $attrs = '';
    if ($hasError) {
        $attrs .= ' aria-invalid="true"';
        $describedBy[] = $fieldId . '-error';
    }

    if (!empty($describedBy)) {
        $uniqueIds = array_values(array_unique($describedBy));
        $attrs .= ' aria-describedby="' . htmlspecialchars(implode(' ', $uniqueIds), ENT_QUOTES, 'UTF-8') . '"';
    }

    return $attrs;
}

/**
 * Render an inline Bootstrap 4 .invalid-feedback error message linked to a form control
 * via its deterministic "{$fieldId}-error" ID (WCAG 2.2 SC 3.3.1, ARIA21).
 *
 * @param string               $fieldId     HTML id of the form control.
 * @param array<string,string> $fieldErrors Map of field key => error message.
 * @param string|null          $fieldKey    Key in $fieldErrors (defaults to $fieldId).
 * @param bool                 $forceBlock  Add 'd-block' so feedback displays outside .input-group.
 * @return string HTML markup for the inline error message, or empty string when no error exists.
 */
function renderFieldErrorFeedback(string $fieldId, array $fieldErrors, ?string $fieldKey = null, bool $forceBlock = true): string {
    $key = ($fieldKey !== null && $fieldKey !== '') ? $fieldKey : $fieldId;
    if (!isset($fieldErrors[$key]) || trim((string)$fieldErrors[$key]) === '') {
        return '';
    }

    $errorId = htmlspecialchars($fieldId . '-error', ENT_QUOTES, 'UTF-8');
    $classes = $forceBlock ? 'invalid-feedback d-block' : 'invalid-feedback';

    return '<div id="' . $errorId . '" class="' . $classes . '">'
        . htmlspecialchars((string)$fieldErrors[$key], ENT_QUOTES, 'UTF-8')
        . '</div>';
}

/**
 * Render a top role="alert" validation error summary with jump links to failing fields
 * (WCAG 2.2 SC 3.3.1, SC 4.1.3, ARIA19, G83, G139).
 *
 * @param array<int,string>    $generalErrors Non-field error messages.
 * @param array<string,string> $fieldErrors   Map of field HTML id => error message.
 * @param array<string,string> $fieldLabels   Optional map of field HTML id => human-readable label.
 * @param array<string,mixed>  $options       Optional settings ('dismissible' => bool, 'class' => string).
 * @return string HTML markup for the error summary alert, or empty string if no errors exist.
 */
function renderErrorSummaryAlert(array $generalErrors, array $fieldErrors = [], array $fieldLabels = [], array $options = []): string {
    $cleanGeneral = [];
    foreach ($generalErrors as $msg) {
        $trimmed = trim((string)$msg);
        if ($trimmed !== '') {
            $cleanGeneral[] = $trimmed;
        }
    }

    $cleanFields = [];
    foreach ($fieldErrors as $fieldId => $msg) {
        $trimmed = trim((string)$msg);
        if ($trimmed !== '') {
            $cleanFields[(string)$fieldId] = $trimmed;
        }
    }

    $totalCount = count($cleanGeneral) + count($cleanFields);
    if ($totalCount === 0) {
        return '';
    }

    $dismissible = array_key_exists('dismissible', $options) ? (bool)$options['dismissible'] : false;
    $classes = ['alert', 'alert-danger'];
    if ($dismissible) {
        $classes[] = 'alert-dismissible';
    }
    if (!empty($options['class']) && is_string($options['class'])) {
        $extraClass = trim($options['class']);
        if ($extraClass !== '') {
            $classes[] = htmlspecialchars($extraClass, ENT_QUOTES, 'UTF-8');
        }
    }

    $heading = isset($options['heading']) && trim((string)$options['heading']) !== ''
        ? trim((string)$options['heading'])
        : ($totalCount === 1
            ? 'Please fix the following error:'
            : sprintf('Please fix the following %d errors:', $totalCount));

    $html = '<div class="' . implode(' ', $classes) . '" role="alert">';
    if ($dismissible) {
        $html .= '<button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>';
    }
    $html .= '<p class="mb-1 font-weight-bold"><i class="fas fa-exclamation-circle mr-1" aria-hidden="true"></i>'
        . htmlspecialchars($heading, ENT_QUOTES, 'UTF-8') . '</p>';
    $html .= '<ul class="mb-0 pl-3">';

    foreach ($cleanGeneral as $msg) {
        $html .= '<li>' . htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') . '</li>';
    }

    foreach ($cleanFields as $fieldId => $msg) {
        $safeHref = '#' . htmlspecialchars($fieldId, ENT_QUOTES, 'UTF-8');
        $label = isset($fieldLabels[$fieldId]) && trim((string)$fieldLabels[$fieldId]) !== ''
            ? trim((string)$fieldLabels[$fieldId]) . ': '
            : '';
        $html .= '<li><a href="' . $safeHref . '" class="alert-link text-white" style="text-decoration: underline;">'
            . htmlspecialchars($label . $msg, ENT_QUOTES, 'UTF-8')
            . '</a></li>';
    }

    $html .= '</ul></div>';

    return $html;
}

/**
 * Determine the optimal ZipArchive compression method for a bulk-downloaded QR file.
 *
 * Already-compressed raster image formats (PNG, JPEG, WebP, GIF) use CM_STORE to avoid
 * redundant CPU work during archive creation, while uncompressed vector formats (SVG, EPS)
 * and unknown extensions keep CM_DEFLATE.
 *
 * @param string $extension File extension (with or without surrounding whitespace, any case).
 * @return int ZipArchive::CM_STORE or ZipArchive::CM_DEFLATE.
 */
function getBulkZipCompressionMethod(string $extension): int {
    $normalized = strtolower(trim($extension));
    if (in_array($normalized, ['png', 'jpg', 'jpeg', 'webp', 'gif'], true)) {
        return ZipArchive::CM_STORE;
    }

    return ZipArchive::CM_DEFLATE;
}

/**
 * Resolve the optional site-wide home or support link configured via ERROR_SUPPORT_URL
 * and ERROR_SUPPORT_LABEL for public QR scan error pages.
 *
 * Accepts only safe http/https URLs (validated via isSafeRedirectUrl()) or valid mailto: addresses.
 *
 * @param string|null $urlOverride   Optional URL override (useful for testing).
 * @param string|null $labelOverride Optional label override (useful for testing).
 * @return array{url: string, label: string, external: bool}|null
 */
if (!function_exists('getErrorSupportLink')) {
function getErrorSupportLink(?string $urlOverride = null, ?string $labelOverride = null): ?array {
    if ($urlOverride !== null) {
        $rawUrl = trim($urlOverride);
    } elseif (defined('ERROR_SUPPORT_URL') && is_string(ERROR_SUPPORT_URL) && trim(ERROR_SUPPORT_URL) !== '') {
        $rawUrl = trim(ERROR_SUPPORT_URL);
    } else {
        $envUrl = getenv('ERROR_SUPPORT_URL');
        $rawUrl = is_string($envUrl) ? trim($envUrl) : '';
    }

    if ($rawUrl === '') {
        return null;
    }

    $isExternal = false;
    if (isSafeRedirectUrl($rawUrl)) {
        $isExternal = true;
    } elseif (preg_match('/^mailto:/i', $rawUrl) && !preg_match('/[\x00-\x20\x7f]/', $rawUrl)) {
        $afterScheme = substr($rawUrl, 7);
        $emailPart = explode('?', $afterScheme, 2)[0];
        if (!filter_var($emailPart, FILTER_VALIDATE_EMAIL)) {
            return null;
        }
    } else {
        return null;
    }

    if ($labelOverride !== null) {
        $rawLabel = trim($labelOverride);
    } elseif (defined('ERROR_SUPPORT_LABEL') && is_string(ERROR_SUPPORT_LABEL) && trim(ERROR_SUPPORT_LABEL) !== '') {
        $rawLabel = trim(ERROR_SUPPORT_LABEL);
    } else {
        $envLabel = getenv('ERROR_SUPPORT_LABEL');
        $rawLabel = is_string($envLabel) ? trim($envLabel) : '';
    }

    $label = $rawLabel !== ''
        ? $rawLabel
        : (stripos($rawUrl, 'mailto:') === 0 ? 'Contact Support' : 'Visit Website');

    return [
        'url' => $rawUrl,
        'label' => $label,
        'external' => $isExternal,
    ];
}
}

/**
 * Return a safe relative URL for reloading the current request on a "Try Again" button.
 *
 * Rejects absolute URLs, protocol-relative URLs, backslashes, and control characters.
 *
 * @param string $fallback Relative fallback URL when REQUEST_URI is unavailable or unsafe.
 * @return string Safe relative URL.
 */
if (!function_exists('getSafeRetryUrl')) {
function getSafeRetryUrl(string $fallback = 'read.php'): string {
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    if (!is_string($uri) || $uri === '' || preg_match('/[\x00-\x1f\x7f\\\\]/', $uri)) {
        return $fallback;
    }
    if (!str_starts_with($uri, '/') || str_starts_with($uri, '//')) {
        return $fallback;
    }

    $parts = parse_url($uri);
    if ($parts === false || isset($parts['scheme']) || isset($parts['host']) || empty($parts['path'])) {
        return $fallback;
    }
    if (!str_starts_with($parts['path'], '/') || str_starts_with($parts['path'], '//')) {
        return $fallback;
    }

    $safe = $parts['path'];
    if (isset($parts['query']) && $parts['query'] !== '') {
        $safe .= '?' . $parts['query'];
    }

    return $safe;
}
}

/**
 * Render the standalone responsive HTML5 error page markup without sending headers or exiting.
 *
 * @param int                 $statusCode HTTP status code (e.g. 400, 403, 404, 405).
 * @param string              $title      Plain-language heading.
 * @param string              $message    Short, user-friendly explanation.
 * @param array<string,mixed> $options    Optional template settings:
 *                                        - icon: 'link_off'|'not_found'|'alert'
 *                                        - variant: 'warning'|'danger'|'info'
 *                                        - status_text: short caption suffix (e.g. 'Disabled link')
 *                                        - page_title: custom HTML <title>
 *                                        - action_label: primary button text
 *                                        - action_url: primary button href
 *                                        - secondary_label: secondary button text
 *                                        - secondary_url: secondary button href
 *                                        - secondary_external: bool
 *                                        - include_support_link: bool (append configured ERROR_SUPPORT_URL)
 * @return string Complete HTML5 document.
 */
if (!function_exists('renderErrorPageHtml')) {
function renderErrorPageHtml(int $statusCode, string $title, string $message, array $options = []): string {
    $icon = isset($options['icon']) && in_array($options['icon'], ['link_off', 'not_found', 'alert'], true)
        ? (string)$options['icon']
        : 'alert';

    $defaultVariant = $icon === 'link_off' ? 'warning' : ($icon === 'not_found' ? 'info' : 'danger');
    $variant = isset($options['variant']) && in_array($options['variant'], ['warning', 'danger', 'info'], true)
        ? (string)$options['variant']
        : $defaultVariant;

    $badgeMap = [
        'warning' => 'error-badge--warning',
        'danger'  => 'error-badge--danger',
        'info'    => 'error-badge--info',
    ];

    $errorStatusCode = $statusCode;
    $errorTitle = $title;
    $errorMessage = $message;
    $statusText = isset($options['status_text']) ? trim((string)$options['status_text']) : '';
    $errorStatusCaption = $statusText !== ''
        ? sprintf('Status %d · %s', $statusCode, $statusText)
        : sprintf('Status %d', $statusCode);
    $errorBadgeClass = $badgeMap[$variant];
    $errorIcon = $icon;
    $errorActionLabel = isset($options['action_label']) ? trim((string)$options['action_label']) : '';
    $errorActionUrl = isset($options['action_url']) ? trim((string)$options['action_url']) : '';

    $errorSecondaryLabel = isset($options['secondary_label']) ? trim((string)$options['secondary_label']) : null;
    $errorSecondaryUrl = isset($options['secondary_url']) ? trim((string)$options['secondary_url']) : null;
    $errorSecondaryExternal = !empty($options['secondary_external']);

    if (($errorSecondaryUrl === null || $errorSecondaryUrl === '') && !empty($options['include_support_link'])) {
        $supportLink = getErrorSupportLink();
        if ($supportLink !== null) {
            $errorSecondaryLabel = $supportLink['label'];
            $errorSecondaryUrl = $supportLink['url'];
            $errorSecondaryExternal = $supportLink['external'];
        }
    }

    $errorPageTitle = isset($options['page_title']) && trim((string)$options['page_title']) !== ''
        ? trim((string)$options['page_title'])
        : 'QR Code Generator — ' . ($statusText !== '' ? $statusText : $title);
    $errorCssHref = 'dist/css/error-page.css';

    $templatePath = (defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__)) . '/includes/error_page.php';

    ob_start();
    include $templatePath;
    return (string)ob_get_clean();
}
}

/**
 * Send HTTP error status headers, render the shared responsive HTML5 error page, and exit.
 *
 * @param int                 $statusCode HTTP status code (e.g. 400, 403, 404, 405).
 * @param string              $title      Plain-language heading.
 * @param string              $message    Short, user-friendly explanation.
 * @param array<string,mixed> $options    Options passed to renderErrorPageHtml(), plus:
 *                                        - headers: list<string> extra HTTP headers to send
 *                                        - exit: bool (default true) whether to terminate execution
 * @return void
 */
if (!function_exists('renderErrorPage')) {
function renderErrorPage(int $statusCode, string $title, string $message, array $options = []): void {
    http_response_code($statusCode);

    if (!headers_sent()) {
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: no-store, private');
        if (!empty($options['headers']) && is_array($options['headers'])) {
            foreach ($options['headers'] as $headerLine) {
                if (is_string($headerLine) && trim($headerLine) !== '') {
                    header($headerLine);
                }
            }
        }
    }

    echo renderErrorPageHtml($statusCode, $title, $message, $options);

    if (!array_key_exists('exit', $options) || $options['exit'] !== false) {
        exit;
    }
}
}

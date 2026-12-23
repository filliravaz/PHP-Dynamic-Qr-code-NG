<?php
require_once 'config/config.php';

if ($_SERVER["REQUEST_METHOD"] !== "GET" || !isset($_GET['id'])) {
    http_response_code(400);
    exit("Method not allowed. Check id parameter");
}

// Validation and sanitization of the input
$rawId = filter_input(INPUT_GET, 'id', FILTER_UNSAFE_RAW);
$id = is_string($rawId) ? trim(strip_tags($rawId)) : '';

// SEC-07: Validate identifier format (max 32 alphanumeric/dash/underscore chars)
if ($id === '' || !preg_match('/^[a-zA-Z0-9_\-]{1,32}$/', $id)) {
    http_response_code(400);
    exit("Invalid ID parameter");
}

$db = getDbInstance();

// Prepared statement lookup using indexed identifier column (SEC-07);
// project only the columns required for redirect validation and scan updates.
$db->where("identifier", $id);
$qrcode = $db->getOne("dynamic_qrcodes", ["id", "state", "link"]);

if (!$qrcode) {
    http_response_code(404);
    exit("QR code not found");
}

// BUG-05: Check state before incrementing scan counter
if (($qrcode['state'] ?? '') === 'enable') {
    $rawLink = trim($qrcode['link'] ?? '');
    // Enforce explicit scheme allowlisting (http/https only) and issue 302 HTTP redirect
    // Same validator as create/edit (rejects userinfo), so legacy rows are re-checked too
    if (isSafeRedirectUrl($rawLink)) {
        // Keep the post-flush scan UPDATE running even after the client disconnects.
        ignore_user_abort(true);

        // Flush the HTTP 302 redirect before waiting on the InnoDB scan UPDATE commit.
        // Note: under Apache mod_php, the worker process remains busy during the post-flush
        // UPDATE, so single-code row-lock contention under extreme bursts is out of scope here.
        header("Location: " . $rawLink, true, 302);
        header("Content-Length: 0");
        header("Connection: close");

        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } else {
            while (ob_get_level() > 0) {
                @ob_end_flush();
            }
            flush();
        }

        // Increment scan count on enabled and valid link using primary key (SEC-07 & BUG-05)
        $db->where("id", (int)$qrcode['id']);
        $db->update('dynamic_qrcodes', [
            'scan' => $db->inc(1)
        ]);
        exit;
    } else {
        http_response_code(400);
        echo 'Invalid URL';
        exit;
    }
} else {
    http_response_code(403);
    echo 'Disabled link';
    exit;
}

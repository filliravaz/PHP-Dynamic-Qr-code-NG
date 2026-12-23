<?php
require_once 'config/config.php';

if (($_SERVER["REQUEST_METHOD"] ?? '') !== "GET" || !isset($_GET['id'])) {
    renderErrorPage(
        400,
        'Missing QR code link',
        'This link is incomplete or could not be opened. Please scan the QR code again.',
        [
            'icon' => 'alert',
            'variant' => 'danger',
            'status_text' => 'Missing QR code ID',
            'action_label' => 'Try Again',
            'action_url' => 'read.php',
            'include_support_link' => true,
        ]
    );
}

// Validation and sanitization of the input
$rawId = filter_input(INPUT_GET, 'id', FILTER_UNSAFE_RAW);
$id = is_string($rawId) ? trim(strip_tags($rawId)) : '';

// SEC-07: Validate identifier format (max 32 alphanumeric/dash/underscore chars)
if ($id === '' || !preg_match('/^[a-zA-Z0-9_\-]{1,32}$/', $id)) {
    renderErrorPage(
        400,
        'Invalid QR code link',
        'The QR code link you opened is not formatted correctly. Please scan the QR code again or ask the sender for a fresh link.',
        [
            'icon' => 'alert',
            'variant' => 'danger',
            'status_text' => 'Invalid QR code ID',
            'action_label' => 'Try Again',
            'action_url' => 'read.php',
            'include_support_link' => true,
        ]
    );
}

$retryUrl = 'read.php?id=' . rawurlencode($id);

$db = getDbInstance();

// Prepared statement lookup using indexed identifier column (SEC-07);
// project only the columns required for redirect validation and scan updates.
$db->where("identifier", $id);
$qrcode = $db->getOne("dynamic_qrcodes", ["id", "state", "link"]);

if (!$qrcode) {
    renderErrorPage(
        404,
        'QR code not found',
        'This QR code no longer exists or may have been removed by its owner.',
        [
            'icon' => 'not_found',
            'variant' => 'info',
            'status_text' => 'QR code not found',
            'action_label' => 'Try Again',
            'action_url' => $retryUrl,
            'include_support_link' => true,
        ]
    );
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
        renderErrorPage(
            400,
            'Destination link unavailable',
            'This QR code points to an invalid or unsupported web address. Please contact the organizer for an updated QR code.',
            [
                'icon' => 'alert',
                'variant' => 'danger',
                'status_text' => 'Invalid destination URL',
                'action_label' => 'Try Again',
                'action_url' => $retryUrl,
                'include_support_link' => true,
            ]
        );
    }
} else {
    renderErrorPage(
        403,
        'This QR link is currently disabled',
        'The owner of this QR code has temporarily paused its destination link. Please check back later or contact the organizer.',
        [
            'icon' => 'link_off',
            'variant' => 'warning',
            'status_text' => 'Disabled link',
            'action_label' => 'Try Again',
            'action_url' => $retryUrl,
            'include_support_link' => true,
        ]
    );
}

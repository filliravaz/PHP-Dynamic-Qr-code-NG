<?php
require_once 'config/config.php';
session_start(['read_and_close' => true]);
require_once BASE_PATH . '/includes/auth_validate.php';

// 1. Bulk zip archive download
if (isset($_GET['zip'])) {
    $zipId = (string)$_GET['zip'];
    if (!preg_match('/^[a-f0-9]{32}$/i', $zipId)) {
        renderErrorPage(
            400,
            'Invalid download link',
            'This bulk archive link is not valid. Return to your QR codes list to generate a new download.',
            [
                'icon' => 'alert',
                'variant' => 'danger',
                'status_text' => 'Invalid archive link',
                'action_label' => 'Back to QR Codes',
                'action_url' => 'dynamic_qrcodes.php',
                'secondary_label' => 'Go to Dashboard',
                'secondary_url' => 'index.php',
            ]
        );
    }

    // Cleanup zip files older than 1 hour in saved_qrcode/zip/
    $zipDir = SAVED_QRCODE_DIRECTORY . 'zip';
    if (is_dir($zipDir)) {
        $now = time();
        $files = scandir($zipDir);
        if ($files !== false) {
            foreach ($files as $f) {
                if (!preg_match('/^qrcodes_[a-f0-9]{32}\.zip$/i', $f)) {
                    continue;
                }
                $target = $zipDir . '/' . $f;
                if (is_file($target) && ($now - filemtime($target) > 3600)) {
                    @unlink($target);
                }
            }
        }
    }

    $zipPath = $zipDir . '/qrcodes_' . $zipId . '.zip';
    if (!file_exists($zipPath) || !is_file($zipPath)) {
        renderErrorPage(
            404,
            'Archive expired or not found',
            'Bulk download archives expire after one download or one hour. Return to your QR codes list to create a new archive.',
            [
                'icon' => 'not_found',
                'variant' => 'info',
                'status_text' => 'Archive unavailable',
                'action_label' => 'Back to QR Codes',
                'action_url' => 'dynamic_qrcodes.php',
                'secondary_label' => 'Go to Dashboard',
                'secondary_url' => 'index.php',
            ]
        );
    }

    $realZipDir = realpath($zipDir);
    $realZipPath = realpath($zipPath);
    if ($realZipDir === false || $realZipPath === false || !str_starts_with($realZipPath, $realZipDir . DIRECTORY_SEPARATOR)) {
        renderErrorPage(
            403,
            'Access denied',
            'You do not have permission to download this archive.',
            [
                'icon' => 'alert',
                'variant' => 'danger',
                'status_text' => 'Access denied',
                'action_label' => 'Back to QR Codes',
                'action_url' => 'dynamic_qrcodes.php',
                'secondary_label' => 'Go to Dashboard',
                'secondary_url' => 'index.php',
            ]
        );
    }

    header('Content-Description: File Transfer');
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="qrcodes_' . $zipId . '.zip"');
    header('Content-Length: ' . filesize($realZipPath));
    header('Pragma: no-cache');
    header('Expires: 0');
    header('Cache-Control: no-store, private');

    // Clean output buffer before streaming
    while (ob_get_level()) {
        ob_end_clean();
    }
    readfile($realZipPath);
    // Delete temporary zip file immediately after streaming (SEC-03)
    @unlink($realZipPath);
    exit;
}

// 2. Individual QR code viewing or downloading
$isView = isset($_GET['view']);
$type = isset($_GET['type']) ? strtolower(trim((string)$_GET['type'])) : '';
$id   = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

$returnUrl = ($type === 'static') ? 'static_qrcodes.php' : 'dynamic_qrcodes.php';
$returnLabel = ($type === 'static')
    ? 'Back to Static QR Codes'
    : (($type === 'dynamic') ? 'Back to Dynamic QR Codes' : 'Back to QR Codes');

$respondDownloadError = static function (
    int $statusCode,
    string $plainText,
    string $title,
    string $message,
    string $statusText,
    string $icon = 'alert',
    string $variant = 'danger'
) use ($isView, $returnLabel, $returnUrl): void {
    if ($isView) {
        http_response_code($statusCode);
        if (!headers_sent()) {
            header('Content-Type: text/plain; charset=UTF-8');
            header('Cache-Control: no-store, private');
        }
        exit($plainText);
    }

    renderErrorPage(
        $statusCode,
        $title,
        $message,
        [
            'icon' => $icon,
            'variant' => $variant,
            'status_text' => $statusText,
            'action_label' => $returnLabel,
            'action_url' => $returnUrl,
            'secondary_label' => 'Go to Dashboard',
            'secondary_url' => 'index.php',
        ]
    );
};

if (!in_array($type, ['dynamic', 'static'], true) || !$id) {
    $respondDownloadError(
        400,
        'Invalid or missing request parameters.',
        'Invalid download request',
        'The download link is missing required QR code details. Return to your QR codes list and try downloading again.',
        'Invalid parameters',
        'alert',
        'danger'
    );
}

$db = getDbInstance();
$db->where('id', $id);
if ($_SESSION['type'] !== 'super') {
    $db->where('id_owner', (int)$_SESSION['user_id']);
}

$row = $db->getOne("{$type}_qrcodes");
if (!$row || empty($row['qrcode'])) {
    $respondDownloadError(
        404,
        'QR code not found or access denied.',
        'QR code not found',
        'This QR code could not be found or you do not have permission to download it.',
        'QR code not found',
        'not_found',
        'info'
    );
}

$safeFilename = basename($row['qrcode']);
$filePath = SAVED_QRCODE_DIRECTORY . $safeFilename;

if (!file_exists($filePath) || !is_file($filePath)) {
    $respondDownloadError(
        404,
        'QR code file not found.',
        'QR code file missing',
        'The image file for this QR code is no longer available on the server. Return to your QR codes list to regenerate or manage it.',
        'File not found',
        'not_found',
        'info'
    );
}

$realStorageDir = realpath(SAVED_QRCODE_DIRECTORY);
$realFilePath   = realpath($filePath);
if ($realStorageDir === false || $realFilePath === false || !str_starts_with($realFilePath, $realStorageDir . DIRECTORY_SEPARATOR)) {
    $respondDownloadError(
        403,
        'Access denied.',
        'Access denied',
        'You do not have permission to access this QR code file.',
        'Access denied',
        'alert',
        'danger'
    );
}

$ext = strtolower(pathinfo($safeFilename, PATHINFO_EXTENSION));
$mimes = [
    'png'  => 'image/png',
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'gif'  => 'image/gif',
    'svg'  => 'image/svg+xml',
    'webp' => 'image/webp',
    'eps'  => 'application/postscript'
];
$mime = $mimes[$ext] ?? 'application/octet-stream';

$disposition = $isView ? 'inline' : 'attachment';
$downloadFilename = (!empty($row['filename']) ? basename($row['filename']) : 'qrcode') . '.' . $ext;
$fileSize = filesize($realFilePath);

if ($isView) {
    $fileMtime = filemtime($realFilePath);
    $etag = '"' . hash('sha256', basename($realFilePath) . ':' . ($fileSize !== false ? $fileSize : 0) . ':' . ($fileMtime !== false ? $fileMtime : 0)) . '"';
    $lastModified = ($fileMtime !== false) ? gmdate('D, d M Y H:i:s', $fileMtime) . ' GMT' : null;

    header_remove('Pragma');
    header_remove('Expires');
    header('Cache-Control: private, max-age=300, must-revalidate');
    header('ETag: ' . $etag);
    if ($lastModified !== null) {
        header('Last-Modified: ' . $lastModified);
    }

    $notModified = false;
    $ifNoneMatch = $_SERVER['HTTP_IF_NONE_MATCH'] ?? '';
    if ($ifNoneMatch !== '') {
        $ifNoneMatchTrimmed = trim($ifNoneMatch);
        if ($ifNoneMatchTrimmed === '*') {
            $notModified = true;
        } else {
            foreach (explode(',', $ifNoneMatchTrimmed) as $candidateTag) {
                $candidateTag = trim($candidateTag);
                if (str_starts_with($candidateTag, 'W/')) {
                    $candidateTag = substr($candidateTag, 2);
                }
                if ($candidateTag === $etag) {
                    $notModified = true;
                    break;
                }
            }
        }
    } elseif (!empty($_SERVER['HTTP_IF_MODIFIED_SINCE']) && $fileMtime !== false) {
        $rawIfModifiedSince = explode(';', $_SERVER['HTTP_IF_MODIFIED_SINCE'])[0];
        $ifModifiedSince = strtotime(trim($rawIfModifiedSince));
        if ($ifModifiedSince !== false && $fileMtime <= $ifModifiedSince) {
            $notModified = true;
        }
    }

    if ($notModified) {
        if ($ext === 'svg') {
            header("Content-Security-Policy: default-src 'none'");
        }
        http_response_code(304);
        exit;
    }
} else {
    header('Cache-Control: no-store, private');
}

header('Content-Type: ' . $mime);
if ($ext === 'svg') {
    // Prevent script execution if SVG is loaded directly in browser (RES-03)
    header("Content-Security-Policy: default-src 'none'");
}
header('Content-Disposition: ' . $disposition . '; filename="' . $downloadFilename . '"');
header('Content-Length: ' . $fileSize);

while (ob_get_level()) {
    ob_end_clean();
}
readfile($realFilePath);
exit;

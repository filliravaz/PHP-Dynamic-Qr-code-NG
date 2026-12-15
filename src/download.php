<?php
require_once 'config/config.php';
session_start(['read_and_close' => true]);
require_once BASE_PATH . '/includes/auth_validate.php';

// 1. Bulk zip archive download
if (isset($_GET['zip'])) {
    $zipId = (string)$_GET['zip'];
    if (!preg_match('/^[a-f0-9]{32}$/i', $zipId)) {
        http_response_code(400);
        exit('Invalid zip identifier format.');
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
        http_response_code(404);
        exit('Zip archive not found or expired.');
    }

    $realZipDir = realpath($zipDir);
    $realZipPath = realpath($zipPath);
    if ($realZipDir === false || $realZipPath === false || !str_starts_with($realZipPath, $realZipDir . DIRECTORY_SEPARATOR)) {
        http_response_code(403);
        exit('Access denied.');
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
$type = isset($_GET['type']) ? strtolower(trim((string)$_GET['type'])) : '';
$id   = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!in_array($type, ['dynamic', 'static'], true) || !$id) {
    http_response_code(400);
    exit('Invalid or missing request parameters.');
}

$db = getDbInstance();
$db->where('id', $id);
if ($_SESSION['type'] !== 'super') {
    $db->where('id_owner', (int)$_SESSION['user_id']);
}

$row = $db->getOne("{$type}_qrcodes");
if (!$row || empty($row['qrcode'])) {
    http_response_code(404);
    exit('QR code not found or access denied.');
}

$safeFilename = basename($row['qrcode']);
$filePath = SAVED_QRCODE_DIRECTORY . $safeFilename;

if (!file_exists($filePath) || !is_file($filePath)) {
    http_response_code(404);
    exit('QR code file not found.');
}

$realStorageDir = realpath(SAVED_QRCODE_DIRECTORY);
$realFilePath   = realpath($filePath);
if ($realStorageDir === false || $realFilePath === false || !str_starts_with($realFilePath, $realStorageDir . DIRECTORY_SEPARATOR)) {
    http_response_code(403);
    exit('Access denied.');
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

$isView = isset($_GET['view']);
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

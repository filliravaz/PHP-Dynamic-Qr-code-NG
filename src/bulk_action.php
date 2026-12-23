<?php
require_once 'config/config.php';
session_start();
require_once BASE_PATH . '/includes/auth_validate.php';
require_once BASE_PATH . '/lib/DynamicQrcode/DynamicQrcode.php';
require_once BASE_PATH . '/lib/StaticQrcode/StaticQrcode.php';

if (!defined('MAX_BULK_ITEMS')) {
    define('MAX_BULK_ITEMS', 100);
}
if (!defined('MAX_BULK_ZIP_BYTES')) {
    define('MAX_BULK_ZIP_BYTES', 50 * 1024 * 1024);
}
if (!defined('MAX_BULK_SKIPPED_ITEMS')) {
    define('MAX_BULK_SKIPPED_ITEMS', 10);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    getCsrfToken();
    header('Content-Type: application/json; charset=utf-8');
    $db = getDbInstance();
    $json = json_decode(file_get_contents('php://input'), true);

    if (!is_array($json) || !isset($json["action"])) {
        releaseSessionLock();
        http_response_code(400);
        echo json_encode([
            'data' => 'Invalid request payload.',
            'status' => 400,
            'csrf_token' => getCsrfToken()
        ]);
        exit();
    }

    $csrfToken = $json['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!validateCsrfToken($csrfToken, false)) {
        releaseSessionLock();
        http_response_code(403);
        echo json_encode([
            'data' => 'Invalid or missing CSRF token.',
            'status' => 403
        ]);
        exit();
    }

    // Release session lock before database queries, file I/O, or ZipArchive compression
    releaseSessionLock();

    if (!isset($json['type']) || !in_array($json['type'], ['dynamic', 'static'], true)) {
        http_response_code(400);
        echo json_encode([
            'data' => 'Invalid or missing type field in the request.',
            'status' => 400,
            'csrf_token' => getCsrfToken()
        ]);
        exit();
    }

    $type = $json['type'];
    $params = isset($json['params']) && is_array($json['params']) ? $json['params'] : [];

    if (count($params) === 0) {
        http_response_code(400);
        echo json_encode([
            'data' => 'No qrcodes were selected.',
            'status' => 400,
            'csrf_token' => getCsrfToken()
        ]);
        exit();
    }

    if (count($params) > MAX_BULK_ITEMS) {
        http_response_code(400);
        echo json_encode([
            'data' => 'Too many qrcodes selected. Maximum allowed per request is ' . MAX_BULK_ITEMS . '.',
            'status' => 400,
            'csrf_token' => getCsrfToken()
        ]);
        exit();
    }

    $validIds = [];
    foreach ($params as $param) {
        if (is_bool($param)) {
            continue;
        }
        $paramId = filter_var($param, FILTER_VALIDATE_INT);
        if ($paramId !== false && $paramId > 0) {
            $validIds[] = (int)$paramId;
        }
    }
    $validIds = array_values(array_unique($validIds));

    if (count($validIds) === 0) {
        http_response_code(400);
        echo json_encode([
            'data' => 'No valid qrcodes were selected.',
            'status' => 400,
            'csrf_token' => getCsrfToken()
        ]);
        exit();
    }

    if ($json["action"] === "download") {
        $instance = ($type === "dynamic") ? new DynamicQrcode() : new StaticQrcode();
        $ownerId = ($_SESSION['type'] !== 'super') ? (int)$_SESSION['user_id'] : null;
        $rows = $instance->getQrcodesByIds($validIds, $ownerId);

        $files = [];
        $skippedCount = 0;
        $skippedItems = [];
        $totalBytes = 0;

        foreach ($rows as $row) {
            $rowLabel = !empty($row['filename']) ? basename((string)$row['filename']) : ('QR code #' . (int)($row['id'] ?? 0));
            $included = false;

            if (!empty($row['qrcode'])) {
                $safeName = basename($row['qrcode']);
                $filePath = SAVED_QRCODE_DIRECTORY . $safeName;
                if (is_file($filePath) && is_readable($filePath)) {
                    $fileSize = filesize($filePath);
                    if ($fileSize !== false) {
                        if ($totalBytes + $fileSize > MAX_BULK_ZIP_BYTES) {
                            http_response_code(400);
                            echo json_encode([
                                'data' => 'Selected files exceed the maximum allowed archive size.',
                                'status' => 400,
                                'csrf_token' => getCsrfToken()
                            ]);
                            exit();
                        }
                        $totalBytes += $fileSize;

                        $ext = strtolower(pathinfo($safeName, PATHINFO_EXTENSION));
                        $displayName = (!empty($row['filename']) ? basename($row['filename']) : 'qrcode') . '_' . $row['id'] . '.' . $ext;
                        $files[] = [
                            'path' => $filePath,
                            'name' => $displayName,
                            'ext' => $ext
                        ];
                        $included = true;
                    }
                }
            }

            if (!$included) {
                $skippedCount++;
                if (count($skippedItems) < MAX_BULK_SKIPPED_ITEMS) {
                    $skippedItems[] = $rowLabel;
                }
            }
        }

        if (count($files) === 0) {
            http_response_code(400);
            echo json_encode([
                'data' => 'No downloadable files found.',
                'status' => 400,
                'included_count' => 0,
                'skipped_count' => $skippedCount,
                'skipped_items' => $skippedItems,
                'csrf_token' => getCsrfToken()
            ]);
            exit();
        }

        $zip = new ZipArchive();
        $uniqid = bin2hex(random_bytes(16));
        $zipDir = SAVED_QRCODE_DIRECTORY . 'zip';
        if (!is_dir($zipDir)) {
            mkdir($zipDir, 0755, true);
        }

        // Clean up archives older than 1 hour to prevent storage exhaustion (SEC-03)
        $now = time();
        $existingZips = scandir($zipDir);
        if ($existingZips !== false) {
            foreach ($existingZips as $ez) {
                if (!preg_match('/^qrcodes_[a-f0-9]{32}\.zip$/i', $ez)) continue;
                $targetFile = $zipDir . '/' . $ez;
                if (is_file($targetFile) && ($now - filemtime($targetFile) > 3600)) {
                    @unlink($targetFile);
                }
            }
        }

        $relative_dir = $zipDir . '/qrcodes_' . $uniqid . '.zip';
        @unlink($relative_dir);
        $url_path = 'download.php?zip=' . $uniqid;

        if ($zip->open($relative_dir, ZipArchive::CREATE) === TRUE) {
            foreach ($files as $fileInfo) {
                if (!$zip->addFile($fileInfo['path'], $fileInfo['name'])) {
                    $zip->close();
                    @unlink($relative_dir);
                    http_response_code(500);
                    echo json_encode([
                        'data' => 'Failed to add file to zip archive.',
                        'status' => 500,
                        'csrf_token' => getCsrfToken()
                    ]);
                    exit();
                }
                if (getBulkZipCompressionMethod($fileInfo['ext']) === ZipArchive::CM_STORE) {
                    $zip->setCompressionName($fileInfo['name'], ZipArchive::CM_STORE);
                }
            }
            if (!$zip->close() || !file_exists($relative_dir)) {
                @unlink($relative_dir);
                http_response_code(500);
                echo json_encode([
                    'data' => 'Failed to finalize zip archive.',
                    'status' => 500,
                    'csrf_token' => getCsrfToken()
                ]);
                exit();
            }

            regenerateCsrfToken();
            echo json_encode([
                'data' => $url_path,
                'status' => 200,
                'included_count' => count($files),
                'skipped_count' => $skippedCount,
                'skipped_items' => $skippedItems,
                'csrf_token' => getCsrfToken()
            ]);
            exit();
        } else {
            http_response_code(500);
            echo json_encode([
                'data' => 'Failed to create zip archive.',
                'status' => 500,
                'csrf_token' => getCsrfToken()
            ]);
            exit();
        }
    } else if ($json["action"] === "delete") {
        if ($type === "dynamic") {
            $instance = new DynamicQrcode();
        } else {
            $instance = new StaticQrcode();
        }

        $ownerId = ($_SESSION['type'] !== 'super') ? (int)$_SESSION['user_id'] : null;
        $existingRows = $instance->getQrcodesByIds($validIds, $ownerId);
        $deletedCount = count($existingRows);

        try {
            $instance->deleteQrcodes($validIds, true);
        } catch (\RuntimeException $e) {
            $status = $e->getCode() === 403 ? 403 : 500;
            http_response_code($status);
            echo json_encode([
                'data' => $e->getMessage(),
                'status' => $status,
                'csrf_token' => getCsrfToken()
            ]);
            exit();
        }

        $typeLabel = ($type === 'dynamic') ? 'dynamic' : 'static';
        if ($deletedCount === 1) {
            $flashMessage = sprintf('1 %s QR code was permanently deleted.', $typeLabel);
        } elseif ($deletedCount > 1) {
            $flashMessage = sprintf('%d %s QR codes were permanently deleted.', $deletedCount, $typeLabel);
        } else {
            $flashMessage = sprintf('No %s QR codes were deleted.', $typeLabel);
        }

        withSessionWrite(function () use ($flashMessage) {
            $_SESSION['success'] = $flashMessage;
            regenerateCsrfToken();
        });

        echo json_encode([
            'action' => "delete",
            'data' => $flashMessage,
            'deleted_count' => $deletedCount,
            'status' => 200,
            'csrf_token' => getCsrfToken()
        ]);
        exit();
    } else {
        http_response_code(400);
        echo json_encode([
            'data' => 'Action not allowed.',
            'status' => 400,
            'csrf_token' => getCsrfToken()
        ]);
        exit();
    }
} else {
    http_response_code(405);
    exit('Method not allowed.');
}

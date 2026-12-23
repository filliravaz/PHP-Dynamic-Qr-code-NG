<?php
require_once 'config/config.php';

use Endroid\QrCode\QrCode as EndroidQrCode;
use Endroid\QrCode\Logo\Logo;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Color\Color;
use Endroid\QrCode\Writer\PngWriter;
use Endroid\QrCode\Writer\SvgWriter;
use Endroid\QrCode\Writer\WebPWriter;

if (!class_exists(EndroidQrCode::class)) {
    if (file_exists(__DIR__ . '/../../vendor/autoload.php')) {
        require_once __DIR__ . '/../../vendor/autoload.php';
    } elseif (defined('BASE_PATH') && file_exists(BASE_PATH . '/vendor/autoload.php')) {
        require_once BASE_PATH . '/vendor/autoload.php';
    } elseif (defined('BASE_PATH') && file_exists(dirname(BASE_PATH) . '/vendor/autoload.php')) {
        require_once dirname(BASE_PATH) . '/vendor/autoload.php';
    }
}

class Qrcode {
    private string $table;
    private string $redirect_url;
    private ?string $uploadedLogoPath = null;
    private ?string $recoveryFormKey = null;
    private ?string $recoveryRedirectUrl = null;
    private ?string $recoveryActiveTab = null;

    /**
     * Configure optional PRG form recovery context for create/edit operations.
     *
     * @param string|null $formKey     Logical form key for flashFormRecovery().
     * @param string|null $redirectUrl Target form URL to redirect back to on failure.
     * @param string|null $activeTab   Optional active static QR tab slug.
     * @return void
     */
    public function setFormRecoveryContext(?string $formKey, ?string $redirectUrl, ?string $activeTab = null): void {
        $this->recoveryFormKey = $formKey;
        $this->recoveryRedirectUrl = $redirectUrl;
        $this->recoveryActiveTab = $activeTab;
    }

    /**
     * Map an internal QR generation Throwable to plain-language user guidance while logging details.
     *
     * @param Throwable $e The caught exception or error.
     * @return string Safe user-facing guidance without PHP class names, file paths, or stack details.
     */
    public static function mapGenerationThrowableToUserMessage(Throwable $e): string {
        error_log(sprintf(
            'QR code generation failure [%s]: %s in %s:%d',
            get_class($e),
            $e->getMessage(),
            $e->getFile(),
            $e->getLine()
        ));

        $msg = strtolower($e->getMessage());
        if (
            strpos($msg, 'overflow') !== false ||
            strpos($msg, 'too long') !== false ||
            strpos($msg, 'capacity') !== false ||
            strpos($msg, 'data length') !== false ||
            strpos($msg, 'max') !== false && strpos($msg, 'length') !== false
        ) {
            return 'The entered content is too long to fit in a QR code. Please shorten the content or choose a lower error correction level and try again.';
        }

        if (
            strpos($msg, 'logo') !== false ||
            strpos($msg, 'image') !== false ||
            strpos($msg, 'gd') !== false ||
            strpos($msg, 'imagick') !== false ||
            strpos($msg, 'png') !== false ||
            strpos($msg, 'jpeg') !== false ||
            strpos($msg, 'webp') !== false
        ) {
            return 'Unable to process the selected logo or image format. Please choose a valid PNG, JPG, or WebP logo or switch to PNG format and try again.';
        }

        if (
            strpos($msg, 'permission') !== false ||
            strpos($msg, 'directory') !== false ||
            strpos($msg, 'failed to open') !== false ||
            strpos($msg, 'disk') !== false ||
            strpos($msg, 'write') !== false
        ) {
            return 'Unable to save the generated QR code right now. Please try again in a moment or contact an administrator.';
        }

        return 'Unable to generate the QR code with the selected settings. Please check your inputs and try again.';
    }

    /**
     * Initializes the QR code generator with the target mode ('static' or 'dynamic').
     *
     * @param string $type The mode of QR code generation ('static' or 'dynamic').
     */
    public function __construct(string $type) {
        if ($type === "static") {
            $this->table = "static_qrcodes";
            $this->redirect_url = "static_qrcodes.php";
        } elseif ($type === "dynamic") {
            $this->table = "dynamic_qrcodes";
            $this->redirect_url = "dynamic_qrcodes.php";
        } else {
            $this->redirect_url = "index.php";
            $this->failure("Type not allowed");
        }
    }

    /**
     * Destructor to clean up any temporary uploaded logo files left on disk.
     */
    public function __destruct() {
        $this->cleanupUploadedLogo();
    }

    /**
     * Sanitizes a user-supplied filename, stripping dangerous characters and path traversal components.
     *
     * @param string $filename The raw input filename.
     * @return string The sanitized filename.
     */
    public function sanitizeFilename(string $filename): string {
        $clean = basename(trim($filename));
        $clean = preg_replace('/[^a-zA-Z0-9_\-\s]/', '', $clean);
        $clean = preg_replace('/\s+/', ' ', $clean);
        return trim($clean) !== '' ? trim($clean) : 'qrcode_' . time();
    }

    /**
     * Constructs a safe, normalized filesystem path for a QR code image file.
     *
     * @param string $filename The base filename.
     * @param string $ext The file extension (e.g. 'png', 'svg', 'webp', 'jpg').
     * @return string The full destination file path.
     */
    public function getSafeFilePath(string $filename, string $ext): string {
        $safeName = $this->sanitizeFilename($filename);
        $safeExt = preg_replace('/[^a-zA-Z0-9]/', '', strtolower($ext));
        return SAVED_QRCODE_DIRECTORY . $safeName . '.' . $safeExt;
    }

    /**
     * Fetches a single QR code record by its ID from the configured database table.
     *
     * @param int|string $id The QR code database identifier.
     * @return array The associative array containing QR code record data.
     */
    public function getQrcode($id) {
        $intId = is_bool($id) ? false : filter_var($id, FILTER_VALIDATE_INT);
        if ($intId === false || $intId <= 0) {
            $this->failure("Qrcode not found");
        }

        $db = getDbInstance();
        $db->where('id', (int)$intId);
        $result = $db->getOne($this->table);

        if ($result !== null) {
            return $result;
        }

        $this->failure("Qrcode not found");
    }

    /**
     * Fetches multiple QR code records by their IDs in chunked IN queries.
     *
     * @param array $ids List of QR code database identifiers.
     * @param int|null $ownerId Optional owner ID filter for non-superadmin users.
     * @return array List of matching QR code record associative arrays.
     */
    public function getQrcodesByIds(array $ids, ?int $ownerId = null): array {
        $validIds = [];
        foreach ($ids as $id) {
            $intId = filter_var($id, FILTER_VALIDATE_INT);
            if ($intId !== false && $intId > 0) {
                $validIds[] = (int)$intId;
            }
        }
        $validIds = array_values(array_unique($validIds));

        if (empty($validIds)) {
            return [];
        }

        $db = getDbInstance();
        $results = [];
        foreach (array_chunk($validIds, 500) as $chunk) {
            $db->where('id', $chunk, 'IN');
            if ($ownerId !== null) {
                $db->where('id_owner', $ownerId);
            }
            $rows = $db->get($this->table);
            if (is_array($rows)) {
                foreach ($rows as $row) {
                    $results[] = $row;
                }
            }
        }

        return $results;
    }

    /**
     * Converts a hexadecimal color string (#RRGGBB or RRGGBB) to an RGB associative array.
     *
     * @param string $hex The hex color string.
     * @param array $default Default RGB array to return if parsing fails.
     * @return array Associative array with keys 'r', 'g', and 'b'.
     */
    private function hexToRgb(string $hex, array $default = ['r' => 0, 'g' => 0, 'b' => 0]): array {
        $hex = ltrim(trim($hex), '#');
        if (preg_match('/^[a-f\d]{6}$/i', $hex)) {
            return [
                'r' => hexdec(substr($hex, 0, 2)),
                'g' => hexdec(substr($hex, 2, 2)),
                'b' => hexdec(substr($hex, 4, 2))
            ];
        }
        return $default;
    }

    /**
     * Normalizes and validates QR code generation options from raw input data.
     *
     * @param array $input_data Array of raw input parameters from form submission.
     * @return array Associative array of validated rendering and styling options.
     */
    private function setOptions(array $input_data): array {
        $errorCorrectionLevel = 'M';
        if (isset($input_data['level']) && in_array(strtoupper($input_data['level']), ['L', 'M', 'Q', 'H'], true)) {
            $errorCorrectionLevel = strtoupper($input_data['level']);
        }

        $size = 300;
        if (isset($input_data['size'])) {
            $size = min(max((int)$input_data['size'], 100), 2000);
        }

        /**
         * Normalizes a hex color string to 6 lowercase hex characters without leading '#'.
         *
         * @param mixed $color The raw color input.
         * @param string $default Fallback hex code.
         * @return string Normalized hex code.
         */
        $normalizeColor = function($color, $default) {
            if (!is_string($color)) {
                return $default;
            }
            $color = ltrim(trim($color), '#');
            if (preg_match('/^[a-f\d]{6}$/i', $color)) {
                return strtolower($color);
            }
            return $default;
        };

        $foreground = $normalizeColor($input_data['foreground'] ?? null, '000000');
        $background = $normalizeColor($input_data['background'] ?? null, 'ffffff');

        $roundBlock = 'margin';
        if (isset($input_data['round_block']) && in_array($input_data['round_block'], ['none', 'margin', 'enlarge', 'shrink', 'dots', 'rounded'], true)) {
            $roundBlock = $input_data['round_block'];
        }

        $logoScale = 0.20;
        if (isset($input_data['logo_scale'])) {
            $scaleVal = (float)$input_data['logo_scale'];
            if ($scaleVal > 1) {
                $scaleVal = $scaleVal / 100;
            }
            $logoScale = min(max($scaleVal, 0.10), 0.35);
        }

        $logoShape = 'circle';
        if (isset($input_data['logo_shape']) && in_array($input_data['logo_shape'], ['circle', 'rounded', 'square', 'none'], true)) {
            $logoShape = $input_data['logo_shape'];
        }

        $gradientType = 'none';
        if (isset($input_data['gradient_type']) && in_array($input_data['gradient_type'], ['linear', 'radial'], true)) {
            $gradientType = $input_data['gradient_type'];
        }

        $gradientColor = $normalizeColor($input_data['gradient_color'] ?? null, '007bff');
        $gradientAngle = isset($input_data['gradient_angle']) ? min(max((int)$input_data['gradient_angle'], 0), 360) : 45;
        $gradientBalance = isset($input_data['gradient_balance']) ? min(max((int)$input_data['gradient_balance'], 10), 90) : 50;
        $gradientDirection = 'vertical';
        if (isset($input_data['gradient_direction']) && in_array($input_data['gradient_direction'], ['vertical', 'horizontal', 'diagonal'], true)) {
            $gradientDirection = $input_data['gradient_direction'];
        }

        $customEyes = !empty($input_data['custom_eyes_enabled']);
        $eyeOuter = ($customEyes && !empty($input_data['eye_outer'])) ? $normalizeColor($input_data['eye_outer'], '') : '';
        $eyeInner = ($customEyes && !empty($input_data['eye_inner'])) ? $normalizeColor($input_data['eye_inner'], '') : '';

        return [
            'errorCorrectionLevel' => $errorCorrectionLevel,
            'size'                 => $size,
            'foreground'           => $foreground,
            'background'           => $background,
            'roundBlock'           => $roundBlock,
            'logoScale'            => $logoScale,
            'logoShape'            => $logoShape,
            'gradientType'         => $gradientType,
            'gradientColor'        => $gradientColor,
            'gradientAngle'        => $gradientAngle,
            'gradientBalance'      => $gradientBalance,
            'gradientDirection'    => $gradientDirection,
            'eyeOuter'             => $eyeOuter,
            'eyeInner'             => $eyeInner
        ];
    }

    /**
     * Resolves logo file path from uploaded file or preset name.
     * Validates file size, MIME type, and decoded dimensions to prevent decompression bombs.
     *
     * @return string|null Path to the validated logo file or null if none provided.
     */
    private function resolveLogoPath(): ?string {
        // 1. Check custom uploaded file
        if (isset($_FILES['logo_file']) && is_array($_FILES['logo_file']) && isset($_FILES['logo_file']['error'])) {
            $error = $_FILES['logo_file']['error'];
            if ($error !== UPLOAD_ERR_NO_FILE) {
                if ($error !== UPLOAD_ERR_OK) {
                    $message = match ($error) {
                        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Uploaded logo exceeds the maximum allowed file size limit.',
                        UPLOAD_ERR_PARTIAL                        => 'Logo file was only partially uploaded.',
                        UPLOAD_ERR_NO_TMP_DIR                     => 'Missing temporary upload directory.',
                        UPLOAD_ERR_CANT_WRITE                     => 'Failed to write uploaded logo to disk.',
                        UPLOAD_ERR_EXTENSION                      => 'A PHP extension stopped the file upload.',
                        default                                   => 'Failed to upload logo file (error code: ' . $error . ').',
                    };
                    $this->failure($message, false, ['logo_file' => $message]);
                }

                $file = $_FILES['logo_file'];
                if (!is_uploaded_file($file['tmp_name']) || $file['size'] <= 0 || $file['size'] > 5 * 1024 * 1024) {
                    $msg = 'Uploaded logo file is invalid or exceeds the maximum allowed file size of 5MB.';
                    $this->failure($msg, false, ['logo_file' => $msg]);
                }

                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file($file['tmp_name']);
                $allowed = ['image/png', 'image/jpeg', 'image/webp'];
                if (!in_array($mime, $allowed, true)) {
                    $msg = 'Uploaded logo must be a PNG, JPEG, or WebP image.';
                    $this->failure($msg, false, ['logo_file' => $msg]);
                }

                $imgInfo = @getimagesize($file['tmp_name']);
                if ($imgInfo === false || empty($imgInfo[0]) || empty($imgInfo[1])) {
                    $msg = 'Uploaded logo is not a valid image or cannot be decoded.';
                    $this->failure($msg, false, ['logo_file' => $msg]);
                }

                $width = (int)$imgInfo[0];
                $height = (int)$imgInfo[1];
                $maxDimension = 2000;
                if ($width > $maxDimension || $height > $maxDimension) {
                    $msg = 'Uploaded logo dimensions exceed the maximum allowed limit of ' . $maxDimension . 'x' . $maxDimension . ' pixels.';
                    $this->failure($msg, false, ['logo_file' => $msg]);
                }

                $logosDir = SAVED_QRCODE_DIRECTORY . 'logos/';
                if (!is_dir($logosDir)) {
                    @mkdir($logosDir, 0755, true);
                }
                $ext = match ($mime) {
                    'image/png'     => 'png',
                    'image/jpeg'    => 'jpg',
                    'image/webp'    => 'webp',
                    default         => 'png'
                };
                $targetName = 'logo_' . bin2hex(random_bytes(8)) . '.' . $ext;
                $targetPath = $logosDir . $targetName;
                if (move_uploaded_file($file['tmp_name'], $targetPath)) {
                    $this->uploadedLogoPath = $targetPath;
                    return $targetPath;
                }

                $msg = 'Failed to save uploaded logo file.';
                $this->failure($msg, false, ['logo_file' => $msg]);
            }
        }

        // 2. Check preset symbol selection
        if (!empty($_POST['preset_logo'])) {
            $presetName = preg_replace('/[^a-zA-Z0-9_\-]/', '', strtolower(trim($_POST['preset_logo'])));
            if ($presetName !== '' && $presetName !== 'none') {
                $baseDir = (defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__, 2)) . '/dist/img/presets/';
                if (file_exists($baseDir . $presetName . '.svg')) {
                    return $baseDir . $presetName . '.svg';
                }
                if (file_exists($baseDir . $presetName . '.png')) {
                    return $baseDir . $presetName . '.png';
                }
            }
        }

        return null;
    }

    /**
     * Determines whether module at (row, col) in an N x N QR code is part of outer eye, inner eye, or body.
     */
    private function getEyeRole(int $row, int $col, int $N): string {
        $isTL = ($row < 7 && $col < 7);
        $isTR = ($row < 7 && $col >= $N - 7);
        $isBL = ($row >= $N - 7 && $col < 7);
        if (!$isTL && !$isTR && !$isBL) return 'body';

        $lr = ($row < 7) ? $row : ($row - ($N - 7));
        $lc = ($col < 7) ? $col : ($col - ($N - 7));

        if ($lr === 0 || $lr === 6 || $lc === 0 || $lc === 6) return 'outer';
        if ($lr >= 2 && $lr <= 4 && $lc >= 2 && $lc <= 4) return 'inner';
        return 'body';
    }

    /**
     * Draws a filled rounded rectangle in GD.
     */
    private function drawFilledRoundRect($im, int $x, int $y, int $w, int $h, int $radius, int $color): void {
        $radius = min($radius, (int)floor($w / 2), (int)floor($h / 2));
        if ($radius <= 0) {
            imagefilledrectangle($im, $x, $y, $x + $w, $y + $h, $color);
            return;
        }
        imagefilledrectangle($im, $x + $radius, $y, $x + $w - $radius, $y + $h, $color);
        imagefilledrectangle($im, $x, $y + $radius, $x + $w, $y + $h - $radius, $color);
        $d = $radius * 2;
        imagefilledellipse($im, $x + $radius, $y + $radius, $d, $d, $color);
        imagefilledellipse($im, $x + $w - $radius, $y + $radius, $d, $d, $color);
        imagefilledellipse($im, $x + $radius, $y + $h - $radius, $d, $d, $color);
        imagefilledellipse($im, $x + $w - $radius, $y + $h - $radius, $d, $d, $color);
    }

    /**
     * Post-processes a rendered raster QR code image in GD:
     * - Applies linear/radial gradients using user-specified rotation angle and balance percentage.
     * - Colors outer and inner corner eye markers independently if enabled.
     * - Carves out the selected punchout shape (circle, rounded square, square) with background padding.
     * - Draws the emblem / logo image centered with alpha blending.
     */
    private function applyRasterStyling($im, array $options, ?string $logoPath) {
        $width = imagesx($im);
        $height = imagesy($im);

        $fg = $this->hexToRgb($options['foreground'], ['r' => 0, 'g' => 0, 'b' => 0]);
        $bg = $this->hexToRgb($options['background'], ['r' => 255, 'g' => 255, 'b' => 255]);
        $gCol = $this->hexToRgb($options['gradientColor'], ['r' => 0, 'g' => 123, 'b' => 255]);

        $customEyes = !empty($options['eyeOuter']) || !empty($options['eyeInner']);
        $eyeOuterRgb = !empty($options['eyeOuter']) ? $this->hexToRgb($options['eyeOuter'], $fg) : $fg;
        $eyeInnerRgb = !empty($options['eyeInner']) ? $this->hexToRgb($options['eyeInner'], $fg) : $fg;

        // Base image is guaranteed black (0) modules on white (255) background.
        // Inward 4-edge scan finds dark module bounds in O(margin * (W + H)) time.
        $minX = $width; $maxX = 0;
        $minY = $height; $maxY = 0;
        $foundDark = false;

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                if (((imagecolorat($im, $x, $y) >> 16) & 0xFF) < 128) {
                    $minY = $y;
                    $foundDark = true;
                    break 2;
                }
            }
        }

        if ($foundDark) {
            for ($y = $height - 1; $y >= $minY; $y--) {
                for ($x = 0; $x < $width; $x++) {
                    if (((imagecolorat($im, $x, $y) >> 16) & 0xFF) < 128) {
                        $maxY = $y;
                        break 2;
                    }
                }
            }
            for ($x = 0; $x < $width; $x++) {
                for ($y = $minY; $y <= $maxY; $y++) {
                    if (((imagecolorat($im, $x, $y) >> 16) & 0xFF) < 128) {
                        $minX = $x;
                        break 2;
                    }
                }
            }
            for ($x = $width - 1; $x >= $minX; $x--) {
                for ($y = $minY; $y <= $maxY; $y++) {
                    if (((imagecolorat($im, $x, $y) >> 16) & 0xFF) < 128) {
                        $maxX = $x;
                        break 2;
                    }
                }
            }
        }

        $moduleSize = 10.0;
        $N = 25;
        if ($foundDark && $maxX > $minX && $maxY > $minY) {
            $qrW = $maxX - $minX + 1;
            $checkY = $minY;
            $eyeRun = 0;
            for ($x = $minX; $x <= $maxX; $x++) {
                $r = (imagecolorat($im, $x, $checkY) >> 16) & 0xFF;
                if ($r < 128) {
                    $eyeRun++;
                } else {
                    break;
                }
            }
            if ($eyeRun > 0) {
                $moduleSize = $eyeRun / 7.0;
            }
            $N = max(21, (int)round($qrW / $moduleSize));
        }

        $cx = $width / 2.0;
        $cy = $height / 2.0;

        $bgAlloc = imagecolorallocate($im, $bg['r'], $bg['g'], $bg['b']);
        $fgAlloc = imagecolorallocate($im, $fg['r'], $fg['g'], $fg['b']);
        $eyeOuterAlloc = imagecolorallocate($im, $eyeOuterRgb['r'], $eyeOuterRgb['g'], $eyeOuterRgb['b']);
        $eyeInnerAlloc = imagecolorallocate($im, $eyeInnerRgb['r'], $eyeInnerRgb['g'], $eyeInnerRgb['b']);

        $gradientType = $options['gradientType'] ?? 'none';
        $hasGradient = ($gradientType !== 'none');
        $gradLut = [];
        $gradLutAlloc = [];
        $ux = 0.0;
        $uy = 0.0;
        $L = 1.0;
        $maxR = 1.0;

        if ($hasGradient) {
            // Precompute Gradient Look-Up Table (1001 steps) and pre-allocated GD colors
            $tMid = max(0.1, min(0.9, ($options['gradientBalance'] ?? 50) / 100.0));
            for ($i = 0; $i <= 1000; $i++) {
                $p = $i / 1000.0;
                if ($p <= $tMid) {
                    $f = ($tMid > 0) ? (0.5 * ($p / $tMid)) : 0.5;
                } else {
                    $f = ($tMid < 1.0) ? (0.5 + 0.5 * (($p - $tMid) / (1.0 - $tMid))) : 0.5;
                }
                $f = max(0.0, min(1.0, $f));
                $gr = (int)round((1.0 - $f) * $fg['r'] + $f * $gCol['r']);
                $gg = (int)round((1.0 - $f) * $fg['g'] + $f * $gCol['g']);
                $gb = (int)round((1.0 - $f) * $fg['b'] + $f * $gCol['b']);
                $gradLut[$i] = ['r' => $gr, 'g' => $gg, 'b' => $gb];
                $gradLutAlloc[$i] = imagecolorallocate($im, $gr, $gg, $gb);
            }

            // Gradient geometry
            $angle = (float)($options['gradientAngle'] ?? 45);
            $rad = $angle * (M_PI / 180.0);
            $ux = cos($rad);
            $uy = sin($rad);
            $drawDim = ($maxX > $minX) ? ($maxX - $minX + 1) : $width;
            $L = max(1.0, ($drawDim / 2.0) * (abs($ux) + abs($uy)));
            $maxR = max(1.0, $drawDim / 1.3);
        }

        $isDots = in_array($options['roundBlock'] ?? 'margin', ['shrink', 'dots'], true);
        $isRounded = ($options['roundBlock'] ?? '') === 'rounded';

        if (!$foundDark) {
            // Blank canvas fallback: fill background cleanly before optional logo compositing
            imagefilledrectangle($im, 0, 0, $width - 1, $height - 1, $bgAlloc);
        } else {
            // Reconstruct the N x N module grid from base image (shared across square, dot, and rounded modes)
            $qrW = max(1, $maxX - $minX + 1);
            $qrH = max(1, $maxY - $minY + 1);
            $cellW = $qrW / $N;
            $cellH = $qrH / $N;

            $matrix = [];
            for ($r = 0; $r < $N; $r++) {
                $yMid = ($isDots || $isRounded)
                    ? (int)round($minY + ($r + 0.5) * $moduleSize)
                    : min($height - 1, (int)floor($minY + ($r + 0.5) * $cellH));
                for ($c = 0; $c < $N; $c++) {
                    $xMid = ($isDots || $isRounded)
                        ? (int)round($minX + ($c + 0.5) * $moduleSize)
                        : min($width - 1, (int)floor($minX + ($c + 0.5) * $cellW));
                    if ($xMid >= 0 && $xMid < $width && $yMid >= 0 && $yMid < $height) {
                        $val = (imagecolorat($im, $xMid, $yMid) >> 16) & 0xFF;
                        $matrix[$r][$c] = ($val < 128);
                    } else {
                        $matrix[$r][$c] = false;
                    }
                }
            }

            if ($isDots || $isRounded) {
                // Clear canvas to user background
                imagefilledrectangle($im, 0, 0, $width - 1, $height - 1, $bgAlloc);

                // Draw customized modules (dots or rounded blocks)
                for ($r = 0; $r < $N; $r++) {
                    for ($c = 0; $c < $N; $c++) {
                        if (!$matrix[$r][$c]) {
                            continue;
                        }

                        $xMid = (int)round($minX + ($c + 0.5) * $moduleSize);
                        $yMid = (int)round($minY + ($r + 0.5) * $moduleSize);

                        $colAlloc = null;
                        if ($customEyes) {
                            $role = $this->getEyeRole($r, $c, $N);
                            if ($role === 'outer' && !empty($options['eyeOuter'])) {
                                $colAlloc = $eyeOuterAlloc;
                            } elseif ($role === 'inner' && !empty($options['eyeInner'])) {
                                $colAlloc = $eyeInnerAlloc;
                            }
                        }

                        if ($colAlloc === null) {
                            if ($gradientType === 'linear') {
                                $proj = ($xMid - $cx) * $ux + ($yMid - $cy) * $uy;
                                $p = max(0.0, min(1.0, ($proj + $L) / (2.0 * $L)));
                                $colAlloc = $gradLutAlloc[(int)round($p * 1000)];
                            } elseif ($gradientType === 'radial') {
                                $dist = sqrt(($xMid - $cx) * ($xMid - $cx) + ($yMid - $cy) * ($yMid - $cy));
                                $p = max(0.0, min(1.0, $dist / $maxR));
                                $colAlloc = $gradLutAlloc[(int)round($p * 1000)];
                            } else {
                                $colAlloc = $fgAlloc;
                            }
                        }

                        if ($isDots) {
                            $dotDiam = max(2, (int)round($moduleSize * 0.84));
                            imagefilledellipse($im, $xMid, $yMid, $dotDiam, $dotDiam, $colAlloc);
                        } else {
                            // Rounded module
                            $x1 = (int)round($minX + $c * $moduleSize + 0.5);
                            $y1 = (int)round($minY + $r * $moduleSize + 0.5);
                            $dim = max(2, (int)round($moduleSize - 1.0));
                            $rad = max(2, (int)round($moduleSize * 0.28));
                            $this->drawFilledRoundRect($im, $x1, $y1, $dim, $dim, $rad, $colAlloc);
                        }
                    }
                }
            } else {
                // Precompute seamless rounded module bounds (no 1px gaps or overlaps)
                $colX1 = [];
                $colX2 = [];
                for ($c = 0; $c < $N; $c++) {
                    $x1 = $minX + (int)round($c * $cellW);
                    $x2 = max($x1, $minX + (int)round(($c + 1) * $cellW) - 1);
                    $colX1[$c] = $x1;
                    $colX2[$c] = $x2;
                }
                $rowY1 = [];
                $rowY2 = [];
                for ($r = 0; $r < $N; $r++) {
                    $y1 = $minY + (int)round($r * $cellH);
                    $y2 = max($y1, $minY + (int)round(($r + 1) * $cellH) - 1);
                    $rowY1[$r] = $y1;
                    $rowY2[$r] = $y2;
                }

                if (!$hasGradient) {
                    // Solid square mode: clear canvas and draw dark modules in O(N^2)
                    imagefilledrectangle($im, 0, 0, $width - 1, $height - 1, $bgAlloc);

                    for ($r = 0; $r < $N; $r++) {
                        $y1 = $rowY1[$r];
                        $y2 = $rowY2[$r];
                        for ($c = 0; $c < $N; $c++) {
                            if (!$matrix[$r][$c]) {
                                continue;
                            }

                            $colAlloc = $fgAlloc;
                            if ($customEyes) {
                                $role = $this->getEyeRole($r, $c, $N);
                                if ($role === 'outer' && !empty($options['eyeOuter'])) {
                                    $colAlloc = $eyeOuterAlloc;
                                } elseif ($role === 'inner' && !empty($options['eyeInner'])) {
                                    $colAlloc = $eyeInnerAlloc;
                                }
                            }

                            imagefilledrectangle($im, $colX1[$c], $y1, $colX2[$c], $y2, $colAlloc);
                        }
                    }
                } else {
                    // Gradient square mode: render gradient on bounded 256x256 canvas and upscale
                    $gradW = min($width, 256);
                    $gradH = min($height, 256);
                    $gradCanvas = imagecreatetruecolor($gradW, $gradH);
                    $gradCanvasLut = [];
                    for ($i = 0; $i <= 1000; $i++) {
                        $entry = $gradLut[$i];
                        $gradCanvasLut[$i] = imagecolorallocate($gradCanvas, $entry['r'], $entry['g'], $entry['b']);
                    }

                    $scaleX = $width / $gradW;
                    $scaleY = $height / $gradH;

                    if ($gradientType === 'linear') {
                        $inv2L = 1.0 / (2.0 * $L);
                        for ($gy = 0; $gy < $gradH; $gy++) {
                            $fyTerm = (($gy + 0.5) * $scaleY - $cy) * $uy;
                            for ($gx = 0; $gx < $gradW; $gx++) {
                                $proj = (($gx + 0.5) * $scaleX - $cx) * $ux + $fyTerm;
                                $p = ($proj + $L) * $inv2L;
                                if ($p < 0.0) {
                                    $p = 0.0;
                                } elseif ($p > 1.0) {
                                    $p = 1.0;
                                }
                                imagesetpixel($gradCanvas, $gx, $gy, $gradCanvasLut[(int)round($p * 1000)]);
                            }
                        }
                    } else {
                        $invMaxR = 1.0 / $maxR;
                        for ($gy = 0; $gy < $gradH; $gy++) {
                            $fy = ($gy + 0.5) * $scaleY - $cy;
                            $fy2 = $fy * $fy;
                            for ($gx = 0; $gx < $gradW; $gx++) {
                                $fx = ($gx + 0.5) * $scaleX - $cx;
                                $p = sqrt($fx * $fx + $fy2) * $invMaxR;
                                if ($p > 1.0) {
                                    $p = 1.0;
                                }
                                imagesetpixel($gradCanvas, $gx, $gy, $gradCanvasLut[(int)round($p * 1000)]);
                            }
                        }
                    }

                    imagecopyresampled($im, $gradCanvas, 0, 0, 0, 0, $width, $height, $gradW, $gradH);
                    imagedestroy($gradCanvas);

                    // Paint 4 outer margin strips with background color
                    if ($minY > 0) {
                        imagefilledrectangle($im, 0, 0, $width - 1, $minY - 1, $bgAlloc);
                    }
                    if ($maxY < $height - 1) {
                        imagefilledrectangle($im, 0, $maxY + 1, $width - 1, $height - 1, $bgAlloc);
                    }
                    if ($minX > 0) {
                        imagefilledrectangle($im, 0, $minY, $minX - 1, $maxY, $bgAlloc);
                    }
                    if ($maxX < $width - 1) {
                        imagefilledrectangle($im, $maxX + 1, $minY, $width - 1, $maxY, $bgAlloc);
                    }

                    // Paint light modules with background and overdraw custom eye modules
                    for ($r = 0; $r < $N; $r++) {
                        $y1 = $rowY1[$r];
                        $y2 = $rowY2[$r];
                        for ($c = 0; $c < $N; $c++) {
                            if (!$matrix[$r][$c]) {
                                imagefilledrectangle($im, $colX1[$c], $y1, $colX2[$c], $y2, $bgAlloc);
                            } elseif ($customEyes) {
                                $role = $this->getEyeRole($r, $c, $N);
                                if ($role === 'outer' && !empty($options['eyeOuter'])) {
                                    imagefilledrectangle($im, $colX1[$c], $y1, $colX2[$c], $y2, $eyeOuterAlloc);
                                } elseif ($role === 'inner' && !empty($options['eyeInner'])) {
                                    imagefilledrectangle($im, $colX1[$c], $y1, $colX2[$c], $y2, $eyeInnerAlloc);
                                }
                            }
                        }
                    }
                }
            }
        }

        // Punchout Shape and Emblem Compositing
        if ($logoPath !== null && file_exists($logoPath)) {
            // 1. Resolve, load, validate dimensions (<= 2000px), and decode logo BEFORE drawing punchout
            $effectiveLogoPath = $logoPath;
            $isSvg = strtolower(pathinfo($logoPath, PATHINFO_EXTENSION)) === 'svg';
            if ($isSvg) {
                $candidatePng = preg_replace('/\.svg$/i', '.png', $logoPath);
                if (file_exists($candidatePng)) {
                    $effectiveLogoPath = $candidatePng;
                } else {
                    $cachedPng = $this->resolveCachedSvgEmblemPng($logoPath);
                    if ($cachedPng !== null) {
                        $effectiveLogoPath = $cachedPng;
                    }
                }
                if ($effectiveLogoPath === $logoPath) {
                    throw new \RuntimeException('Selected emblem cannot be rendered for raster output.');
                }
            }

            $logoData = @file_get_contents($effectiveLogoPath);
            if ($logoData === false || $logoData === '') {
                throw new \RuntimeException('Failed to read logo image file.');
            }

            $imgInfo = @getimagesizefromstring($logoData);
            if ($imgInfo === false || empty($imgInfo[0]) || empty($imgInfo[1])) {
                throw new \RuntimeException('Logo image is invalid or unreadable.');
            }

            $maxLogoDim = 2000;
            if ((int)$imgInfo[0] > $maxLogoDim || (int)$imgInfo[1] > $maxLogoDim) {
                throw new \RuntimeException('Logo image dimensions exceed the maximum allowed limit of ' . $maxLogoDim . 'x' . $maxLogoDim . ' pixels.');
            }

            $logoGd = @imagecreatefromstring($logoData);
            if ($logoGd === false) {
                throw new \RuntimeException('Failed to decode logo image for raster output.');
            }

            $logoPixelSize = (int)round($width * $options['logoScale']);
            $logoX = (int)round(($width - $logoPixelSize) / 2.0);
            $logoY = (int)round(($height - $logoPixelSize) / 2.0);
            $punchoutPadding = max(4, (int)round($moduleSize * 0.8));
            $bgAlloc = imagecolorallocate($im, $bg['r'], $bg['g'], $bg['b']);

            // 2. Draw Punchout Background only after logo validation & decoding succeed
            if ($options['logoShape'] === 'circle') {
                $radius = ($logoPixelSize / 2.0) + $punchoutPadding;
                $diam = (int)round($radius * 2.0);
                imagefilledellipse($im, (int)round($cx), (int)round($cy), $diam, $diam, $bgAlloc);
            } elseif ($options['logoShape'] === 'square') {
                $px = $logoX - $punchoutPadding;
                $py = $logoY - $punchoutPadding;
                $pdim = $logoPixelSize + ($punchoutPadding * 2);
                imagefilledrectangle($im, $px, $py, $px + $pdim, $py + $pdim, $bgAlloc);
            } elseif ($options['logoShape'] === 'rounded') {
                $px = $logoX - $punchoutPadding;
                $py = $logoY - $punchoutPadding;
                $pdim = $logoPixelSize + ($punchoutPadding * 2);
                $this->drawFilledRoundRect($im, $px, $py, $pdim, $pdim, 8, $bgAlloc);
            }

            // 3. Composite decoded emblem onto QR canvas
            imagealphablending($im, true);
            imagesavealpha($im, true);
            imagecopyresampled(
                $im,
                $logoGd,
                $logoX,
                $logoY,
                0,
                0,
                $logoPixelSize,
                $logoPixelSize,
                imagesx($logoGd),
                imagesy($logoGd)
            );
            imagedestroy($logoGd);
        }

        return $im;
    }

    /**
     * Resolves an SVG emblem to a cached raster PNG in the temp directory,
     * reusing existing non-empty cache files and publishing new renders via
     * a unique sibling temp file and atomic rename().
     *
     * @param string $logoPath Path to the source SVG emblem.
     * @param string|null $cacheDir Optional cache directory (defaults to sys_get_temp_dir()).
     * @param callable|null $rasterizer Optional callback fn(string $svgPath, string $tmpWritePath): bool
     *                                  for rasterizing the SVG into the temporary write path.
     * @return string|null Path to a valid cached PNG file, or null if rasterization is unavailable or fails.
     */
    private function resolveCachedSvgEmblemPng(
        string $logoPath,
        ?string $cacheDir = null,
        ?callable $rasterizer = null
    ): ?string {
        $dir = $cacheDir ?? sys_get_temp_dir();
        clearstatcache(true, $logoPath);
        $mtime = @filemtime($logoPath);
        $tempPng = rtrim($dir, '/\\') . '/logo_raster_' . md5($logoPath . ($mtime !== false ? (string)$mtime : '')) . '.png';

        clearstatcache(true, $tempPng);
        $existingSize = is_file($tempPng) ? @filesize($tempPng) : false;
        if ($existingSize !== false && $existingSize > 0) {
            return $tempPng;
        }

        if ($rasterizer === null) {
            if (!extension_loaded('imagick') || !class_exists(\Imagick::class)) {
                return null;
            }
            $rasterizer = static function (string $svgPath, string $tmpWritePath): bool {
                $imLogo = new \Imagick();
                try {
                    $imLogo->setBackgroundColor(new \ImagickPixel('transparent'));
                    $imLogo->readImage($svgPath);
                    $imLogo->setImageFormat('png32');
                    return $imLogo->writeImage('png32:' . $tmpWritePath);
                } finally {
                    $imLogo->clear();
                    $imLogo->destroy();
                }
            };
        }

        $tmpWritePath = null;
        try {
            $tmpWritePath = $tempPng . '.' . bin2hex(random_bytes(8)) . '.tmp';
            $written = $rasterizer($logoPath, $tmpWritePath);
            clearstatcache(true, $tmpWritePath);
            $tmpSize = is_file($tmpWritePath) ? @filesize($tmpWritePath) : false;
            if ($written !== false && $tmpSize !== false && $tmpSize > 0) {
                if (@rename($tmpWritePath, $tempPng)) {
                    clearstatcache(true, $tempPng);
                    $finalSize = is_file($tempPng) ? @filesize($tempPng) : false;
                    if ($finalSize !== false && $finalSize > 0) {
                        return $tempPng;
                    }
                }
            }
        } catch (\Throwable $e) {
            // Fall through to cleanup and null return so the caller throws RuntimeException.
        } finally {
            if ($tmpWritePath !== null && is_file($tmpWritePath)) {
                @unlink($tmpWritePath);
            }
        }

        return null;
    }

    /**
     * Applies custom outer and inner finder-pattern eye colors to non-compact SVG QR output.
     *
     * Expects SvgWriter output generated with ['compact' => false] so individual modules are
     * represented as <use x="..." y="..." xlink:href="#block"/> elements referencing <rect id="block"/>.
     *
     * @param string $svgContent Rendered SVG markup.
     * @param array $options Normalized QR rendering options containing eyeOuter and/or eyeInner.
     * @return string SVG markup with custom eye block definitions and finder-pattern references.
     */
    private function applySvgCustomEyes(string $svgContent, array $options): string {
        $eyeOuter = !empty($options['eyeOuter']) ? '#' . ltrim((string)$options['eyeOuter'], '#') : '';
        $eyeInner = !empty($options['eyeInner']) ? '#' . ltrim((string)$options['eyeInner'], '#') : '';
        if ($eyeOuter === '' && $eyeInner === '') {
            return $svgContent;
        }

        if (!preg_match('/<rect\b[^>]*\bid=["\']block["\'][^>]*\/?>/i', $svgContent, $blockMatch)) {
            return $svgContent;
        }
        $blockTag = $blockMatch[0];
        if (!preg_match('/\bwidth=["\']\s*([\d.]+)\s*["\']/i', $blockTag, $wMatch)) {
            return $svgContent;
        }
        $blockSize = (float)$wMatch[1];
        if ($blockSize <= 0.0) {
            return $svgContent;
        }

        if (!preg_match_all(
            '/<use\b[^>]*\bx=["\']\s*([-+]?\d+(?:\.\d+)?)\s*["\'][^>]*\by=["\']\s*([-+]?\d+(?:\.\d+)?)\s*["\'][^>]*\b(?:xlink:)?href=["\']#block["\'][^>]*\/?>/i',
            $svgContent,
            $useMatches,
            PREG_SET_ORDER
        ) || empty($useMatches)) {
            return $svgContent;
        }

        $minX = INF;
        $maxX = -INF;
        $minY = INF;
        $maxY = -INF;
        foreach ($useMatches as $m) {
            $x = (float)$m[1];
            $y = (float)$m[2];
            if ($x < $minX) $minX = $x;
            if ($x > $maxX) $maxX = $x;
            if ($y < $minY) $minY = $y;
            if ($y > $maxY) $maxY = $y;
        }

        $N = max(21, (int)round(($maxX - $minX) / $blockSize) + 1);

        $extraDefs = '';
        $cloneBlockDef = function (string $newId, string $fillColor) use ($blockTag): string {
            $cloned = preg_replace('/\bid=["\']block["\']/i', 'id="' . $newId . '"', $blockTag, 1);
            if (preg_match('/\bfill=["\'][^"\']*["\']/i', $cloned)) {
                $cloned = preg_replace('/\bfill=["\'][^"\']*["\']/i', 'fill="' . $fillColor . '"', $cloned, 1);
            } else {
                $cloned = preg_replace('/(\/?>)$/', ' fill="' . $fillColor . '"$1', $cloned, 1);
            }
            return $cloned;
        };

        if ($eyeOuter !== '') {
            $extraDefs .= $cloneBlockDef('block-eye-outer', $eyeOuter);
        }
        if ($eyeInner !== '') {
            $extraDefs .= $cloneBlockDef('block-eye-inner', $eyeInner);
        }

        $svgContent = preg_replace(
            '/(<rect\b[^>]*\bid=["\']block["\'][^>]*\/?>)/i',
            '$1' . $extraDefs,
            $svgContent,
            1
        );

        return preg_replace_callback(
            '/<use\b[^>]*\b(?:xlink:)?href=["\']#block["\'][^>]*\/?>/i',
            function (array $match) use ($minX, $minY, $blockSize, $N, $eyeOuter, $eyeInner): string {
                $tag = $match[0];
                if (
                    !preg_match('/\bx=["\']\s*([-+]?\d+(?:\.\d+)?)\s*["\']/i', $tag, $xm) ||
                    !preg_match('/\by=["\']\s*([-+]?\d+(?:\.\d+)?)\s*["\']/i', $tag, $ym)
                ) {
                    return $tag;
                }
                $col = (int)round(((float)$xm[1] - $minX) / $blockSize);
                $row = (int)round(((float)$ym[1] - $minY) / $blockSize);
                $role = $this->getEyeRole($row, $col, $N);
                if ($role === 'outer' && $eyeOuter !== '') {
                    return preg_replace('/(\b(?:xlink:)?href=["\'])#block(["\'])/i', '$1#block-eye-outer$2', $tag, 1);
                }
                if ($role === 'inner' && $eyeInner !== '') {
                    return preg_replace('/(\b(?:xlink:)?href=["\'])#block(["\'])/i', '$1#block-eye-inner$2', $tag, 1);
                }
                return $tag;
            },
            $svgContent
        );
    }

    /**
     * Persists rendered PNG bytes to disk in the requested raster format,
     * bypassing GD decode/re-encode for unstyled PNGs and avoiding redundant
     * canvas copies in the GD fallback path.
     *
     * @param string $pngBytes Raw PNG bytes returned by Endroid PngWriter.
     * @param string $filename Destination file path.
     * @param string $fileExt Target raster extension ('png', 'webp', 'jpg', 'jpeg').
     * @param bool $skipRasterStyling Whether raster styling and logo compositing can be bypassed.
     * @param array $options Normalized QR rendering options.
     * @param string|null $logoPath Resolved path to logo file, if any.
     * @return void
     * @throws \RuntimeException If GD decoding fails or the output file cannot be written.
     */
    private function saveRasterQrResult(
        string $pngBytes,
        string $filename,
        string $fileExt,
        bool $skipRasterStyling,
        array $options,
        ?string $logoPath
    ): void {
        if ($skipRasterStyling && $fileExt === 'png') {
            if ($pngBytes === '' || @file_put_contents($filename, $pngBytes) === false) {
                throw new \RuntimeException("Failed to save final QR image to " . $filename);
            }
            return;
        }

        $rawIm = @imagecreatefromstring($pngBytes);
        if ($rawIm === false) {
            throw new \RuntimeException("Failed to initialize GD image from generated QR data.");
        }

        // Ensure a genuine TrueColor GD image without redundant canvas copies
        if (imageistruecolor($rawIm)) {
            $im = $rawIm;
        } elseif (imagepalettetotruecolor($rawIm)) {
            $im = $rawIm;
        } else {
            $w = imagesx($rawIm);
            $h = imagesy($rawIm);
            $im = imagecreatetruecolor($w, $h);
            imagecopy($im, $rawIm, 0, 0, 0, 0, $w, $h);
            imagedestroy($rawIm);
        }

        try {
            if (!$skipRasterStyling) {
                $im = $this->applyRasterStyling($im, $options, $logoPath);
            }

            $saved = match ($fileExt) {
                'webp'        => function_exists('imagewebp') ? @imagewebp($im, $filename, 95) : @imagepng($im, $filename, 6),
                'jpg', 'jpeg' => @imagejpeg($im, $filename, 95),
                default       => @imagepng($im, $filename, 6)
            };
        } finally {
            imagedestroy($im);
        }

        if (!$saved) {
            throw new \RuntimeException("Failed to save final QR image to " . $filename);
        }
    }

    /**
     * Generates a new QR code image, applies raster or vector styling, and persists the record to the database.
     *
     * @param array $input_data Rendering options and form parameters.
     * @param array $data_to_db Database record columns to insert.
     * @param string $data_to_qrcode URL-encoded payload to encode into QR code.
     * @return void
     */
    public function addQrcode(array $input_data, array $data_to_db, string $data_to_qrcode): void {
        $options = $this->setOptions($input_data);

        $allowedFormats = ['png', 'svg', 'webp', 'jpg', 'jpeg'];
        $format = strtolower(trim($data_to_db['format'] ?? 'png'));
        if ($format === 'gif' || $format === 'eps') {
            $format = 'png';
        }
        if ($format === 'webp' && !function_exists('imagewebp')) {
            $format = 'png';
        }
        if (!in_array($format, $allowedFormats, true)) {
            $msg = 'Invalid image format requested. Please select PNG, SVG, WebP, or JPEG.';
            $this->failure($msg, false, ['format' => $msg]);
        }

        $fileExt = ($format === 'jpeg') ? 'jpg' : $format;
        $data_to_db['format'] = $fileExt;
        $data_to_db['filename'] = $this->sanitizeFilename($data_to_db['filename']);
        // SEC-06: Use unique internal identifier for disk storage to prevent collisions and namespace squatting
        $diskIdentifier = bin2hex(random_bytes(16));
        $data_to_db['qrcode'] = $diskIdentifier . '.' . $fileExt;
        $filename = SAVED_QRCODE_DIRECTORY . $data_to_db['qrcode'];

        $logoPath = $this->resolveLogoPath();

        try {

        // When a center logo is used, elevate ECC level to High or Quartile to ensure scanability
        $eccLevelChoice = $options['errorCorrectionLevel'];
        if ($logoPath !== null) {
            $eccLevelChoice = in_array($eccLevelChoice, ['Q', 'H'], true) ? $eccLevelChoice : 'H';
        }

        $payload = urldecode($data_to_qrcode);

        // Render QR Code using Endroid QrCode
        if (class_exists(EndroidQrCode::class)) {
            $eccEnum = match ($eccLevelChoice) {
                'L'     => ErrorCorrectionLevel::Low,
                'Q'     => ErrorCorrectionLevel::Quartile,
                'H'     => ErrorCorrectionLevel::High,
                default => ErrorCorrectionLevel::Medium
            };

            $roundBlockEnum = match ($options['roundBlock']) {
                'none'    => RoundBlockSizeMode::None,
                'enlarge' => RoundBlockSizeMode::Enlarge,
                'shrink'  => RoundBlockSizeMode::Shrink,
                default   => RoundBlockSizeMode::Margin
            };

            $fg = $this->hexToRgb($options['foreground'], ['r' => 0, 'g' => 0, 'b' => 0]);
            $bg = $this->hexToRgb($options['background'], ['r' => 255, 'g' => 255, 'b' => 255]);

            try {
                $dir = dirname($filename);
                if (!is_dir($dir)) {
                    @mkdir($dir, 0755, true);
                }

                if ($fileExt === 'svg') {
                    $hasCustomEyes = !empty($options['eyeOuter']) || !empty($options['eyeInner']);
                    $writer = new SvgWriter();
                    $qrCode = new EndroidQrCode(
                        data: $payload,
                        encoding: new Encoding('UTF-8'),
                        errorCorrectionLevel: $eccEnum,
                        size: $options['size'],
                        margin: 10,
                        roundBlockSizeMode: $roundBlockEnum,
                        foregroundColor: new Color($fg['r'], $fg['g'], $fg['b']),
                        backgroundColor: new Color($bg['r'], $bg['g'], $bg['b'])
                    );

                    $logo = null;
                    if ($logoPath !== null && file_exists($logoPath) && class_exists(Logo::class)) {
                        $logoWidth = (int)round($options['size'] * $options['logoScale']);
                        $logo = new Logo(
                            path: $logoPath,
                            resizeToWidth: $logoWidth,
                            resizeToHeight: $logoWidth,
                            punchoutBackground: false
                        );
                    }

                    $writerOptions = [];
                    if (in_array($options['roundBlock'], ['shrink', 'dots', 'rounded'], true) || $hasCustomEyes) {
                        $writerOptions['compact'] = false;
                    }
                    $result = !empty($writerOptions) ? $writer->write($qrCode, $logo, options: $writerOptions) : $writer->write($qrCode, $logo);
                    $svgContent = $result->getString();

                    $vbMinX = 0.0;
                    $vbMinY = 0.0;
                    $vbW = (float)$options['size'];
                    $vbH = (float)$options['size'];
                    if (preg_match('/viewBox=["\']\s*(-?[\d.]+)[,\s]+(-?[\d.]+)[,\s]+(-?[\d.]+)[,\s]+(-?[\d.]+)\s*["\']/i', $svgContent, $vbMatches)) {
                        $vbMinX = (float)$vbMatches[1];
                        $vbMinY = (float)$vbMatches[2];
                        $vbW = (float)$vbMatches[3];
                        $vbH = (float)$vbMatches[4];
                    }
                    $cx = $vbMinX + ($vbW / 2);
                    $cy = $vbMinY + ($vbH / 2);

                    if ($options['gradientType'] !== 'none') {
                        $c1 = $this->hexToRgb($options['foreground']);
                        $c2 = $this->hexToRgb($options['gradientColor']);
                        $midR = (int)round(($c1['r'] + $c2['r']) / 2);
                        $midG = (int)round(($c1['g'] + $c2['g']) / 2);
                        $midB = (int)round(($c1['b'] + $c2['b']) / 2);
                        $midHex = sprintf('#%02x%02x%02x', $midR, $midG, $midB);

                        $fgHex = '#' . $options['foreground'];
                        $gHex = '#' . $options['gradientColor'];

                        if ($options['gradientType'] === 'radial') {
                            $r = max($vbW, $vbH) * 0.7;
                            $gradDef = '<defs><radialGradient id="qr-grad" gradientUnits="userSpaceOnUse" cx="' . $cx . '" cy="' . $cy . '" r="' . $r . '">'
                                     . '<stop offset="0%" stop-color="' . $fgHex . '"/>'
                                     . '<stop offset="' . $options['gradientBalance'] . '%" stop-color="' . $midHex . '"/>'
                                     . '<stop offset="100%" stop-color="' . $gHex . '"/>'
                                     . '</radialGradient></defs>';
                        } else {
                            $angle = $options['gradientAngle'];
                            $x1 = $vbMinX;
                            $y1 = $cy;
                            $x2 = $vbMinX + $vbW;
                            $y2 = $cy;
                            $gradDef = '<defs><linearGradient id="qr-grad" gradientUnits="userSpaceOnUse" x1="' . $x1 . '" y1="' . $y1 . '" x2="' . $x2 . '" y2="' . $y2 . '" gradientTransform="rotate(' . $angle . ', ' . $cx . ', ' . $cy . ')">'
                                     . '<stop offset="0%" stop-color="' . $fgHex . '"/>'
                                     . '<stop offset="' . $options['gradientBalance'] . '%" stop-color="' . $midHex . '"/>'
                                     . '<stop offset="100%" stop-color="' . $gHex . '"/>'
                                     . '</linearGradient></defs>';
                        }

                        $svgContent = preg_replace('/(<svg[^>]*>)/i', '$1' . $gradDef, $svgContent, 1);
                        $svgContent = str_ireplace('fill="' . $fgHex . '"', 'fill="url(#qr-grad)"', $svgContent);
                    }

                    if (in_array($options['roundBlock'], ['shrink', 'dots', 'rounded'], true)) {
                        $ratio = ($options['roundBlock'] === 'rounded') ? 0.25 : 0.40;
                        /**
                         * Calculates user-unit rx and ry attributes based on the block rect width.
                         *
                         * @param array $matches Regular expression match groups.
                         * @return string Modified rect element.
                         */
                        $svgContent = preg_replace_callback(
                            '/(<rect\b(?![^>]*\brx=)[^>]*\bid=["\']?block["\']?[^\/>]*)(\/?>)/i',
                            function ($matches) use ($ratio) {
                                $tag = $matches[1];
                                $close = $matches[2];
                                if (preg_match('/\bwidth=["\']\s*([\d.]+)\s*["\']/i', $tag, $wMatch)) {
                                    $blockWidth = (float)$wMatch[1];
                                    $radius = round($blockWidth * $ratio, 4);
                                    return $tag . ' rx="' . $radius . '" ry="' . $radius . '"' . $close;
                                }
                                return $matches[0];
                            },
                            $svgContent
                        );
                    }

                    if ($hasCustomEyes) {
                        $svgContent = $this->applySvgCustomEyes($svgContent, $options);
                    }

                    if ($options['logoShape'] === 'circle') {
                        $punchRadius = ($vbW * $options['logoScale'] / 2) + 6;
                        $punchDef = '<circle cx="' . $cx . '" cy="' . $cy . '" r="' . $punchRadius . '" fill="#' . $options['background'] . '"/>';
                        $svgContent = preg_replace('/(<image\b)/i', $punchDef . '$1', $svgContent, 1);
                    } elseif ($options['logoShape'] === 'rounded') {
                        $dim = ($vbW * $options['logoScale']) + 12;
                        $pX = $vbMinX + (($vbW - $dim) / 2);
                        $pY = $vbMinY + (($vbH - $dim) / 2);
                        $punchDef = '<rect x="' . $pX . '" y="' . $pY . '" width="' . $dim . '" height="' . $dim . '" rx="8" ry="8" fill="#' . $options['background'] . '"/>';
                        $svgContent = preg_replace('/(<image\b)/i', $punchDef . '$1', $svgContent, 1);
                    } elseif ($options['logoShape'] === 'square') {
                        $dim = ($vbW * $options['logoScale']) + 12;
                        $pX = $vbMinX + (($vbW - $dim) / 2);
                        $pY = $vbMinY + (($vbH - $dim) / 2);
                        $punchDef = '<rect x="' . $pX . '" y="' . $pY . '" width="' . $dim . '" height="' . $dim . '" fill="#' . $options['background'] . '"/>';
                        $svgContent = preg_replace('/(<image\b)/i', $punchDef . '$1', $svgContent, 1);
                    }

                    file_put_contents($filename, $svgContent);
                } else {
                    $needsRasterStyling = in_array($options['roundBlock'] ?? 'margin', ['shrink', 'dots', 'rounded'], true)
                        || ($options['gradientType'] ?? 'none') !== 'none'
                        || !empty($options['eyeOuter'])
                        || !empty($options['eyeInner']);
                    $skipRasterStyling = !$needsRasterStyling && $logoPath === null;

                    $writer = new PngWriter();
                    $qrCode = new EndroidQrCode(
                        data: $payload,
                        encoding: new Encoding('UTF-8'),
                        errorCorrectionLevel: $eccEnum,
                        size: $options['size'],
                        margin: 10,
                        roundBlockSizeMode: $roundBlockEnum,
                        foregroundColor: $skipRasterStyling ? new Color($fg['r'], $fg['g'], $fg['b']) : new Color(0, 0, 0),
                        backgroundColor: $skipRasterStyling ? new Color($bg['r'], $bg['g'], $bg['b']) : new Color(255, 255, 255)
                    );

                    $writerOptions = ($skipRasterStyling && defined(PngWriter::class . '::WRITER_OPTION_NUMBER_OF_COLORS'))
                        ? [PngWriter::WRITER_OPTION_NUMBER_OF_COLORS => null]
                        : [];
                    $result = !empty($writerOptions) ? $writer->write($qrCode, options: $writerOptions) : $writer->write($qrCode);
                    $this->saveRasterQrResult($result->getString(), $filename, $fileExt, $skipRasterStyling, $options, $logoPath);
                }
            } catch (Throwable $e) {
                $this->failure(self::mapGenerationThrowableToUserMessage($e));
            }
        } else {
            $this->failure("QR generator dependency is unavailable. Please contact an administrator.");
        }

        $db = getDbInstance();
        $last_id = $db->insert($this->table, $data_to_db);

        if ($last_id) {
            $this->success('Qr code added successfully!');
        } else {
            if (file_exists($filename)) {
                @unlink($filename);
            }
            error_log('Insert failed: ' . $db->getLastError());
            $this->failure('Failed to create QR code.');
        }
        } finally {
            $this->cleanupUploadedLogo();
        }
    }

    /**
     * Updates an existing QR code record in the database and renames associated files if necessary.
     *
     * @param array $input_data Raw form input containing ID and update fields.
     * @param array $data_to_db Columns to update in the database.
     * @return void
     */
    /**
     * Updates an existing QR code metadata record without mutating internal storage identifiers (SEC-06).
     *
     * @param array $input_data Raw form input containing ID and update fields.
     * @param array $data_to_db Columns to update in the database.
     * @return void
     */
    public function editQrcode(array $input_data, array $data_to_db): void {
        $rawId = $input_data["id"] ?? null;
        $intId = is_bool($rawId) ? false : filter_var($rawId, FILTER_VALIDATE_INT);
        if ($intId === false || $intId <= 0) {
            $this->failure("Qrcode not found");
        }

        $db = getDbInstance();
        $old_qrcode = $this->getQrcode((int)$intId);

        $data_to_db['filename'] = $this->sanitizeFilename($data_to_db['filename']);
        // SEC-06 & CWE-639: Do not accept a user-supplied basename as the record's file reference.
        // Preserve existing reference or resolve and validate the record's actual image on disk.
        if (!empty($old_qrcode['qrcode'])) {
            $data_to_db['qrcode'] = $old_qrcode['qrcode'];
        } else {
            $origFormat = preg_replace('/[^a-zA-Z0-9]/', '', strtolower($old_qrcode['format'] ?? 'png'));
            $origFilename = $this->sanitizeFilename($old_qrcode['filename'] ?? '');
            $legacyDiskName = (!empty($origFilename) && !empty($origFormat)) ? ($origFilename . '.' . $origFormat) : null;
            $legacyPath = ($legacyDiskName !== null) ? (SAVED_QRCODE_DIRECTORY . $legacyDiskName) : null;

            if ($legacyPath !== null && file_exists($legacyPath) && is_file($legacyPath)) {
                $data_to_db['qrcode'] = $legacyDiskName;
            } else {
                $data_to_db['qrcode'] = $old_qrcode['qrcode'] ?? null;
            }
        }

        $db->where('id', (int)$intId);
        $stat = $db->update($this->table, $data_to_db);

        if ($stat) {
            $this->success('Qr code updated successfully!');
        } else {
            error_log('Update failed: ' . $db->getLastError());
            $this->failure('Failed to update QR code.');
        }
    }

    /**
     * Safely deletes a QR code database record and removes the corresponding image file from disk.
     *
     * @param int|string $id ID of the QR code to delete (untrusted input is validated here).
     * @param bool $async Whether the deletion request is asynchronous (suppresses flash message).
     * @return void
     */
    public function deleteQrcode($id, bool $async = false): void {
        $intId = is_bool($id) ? false : filter_var($id, FILTER_VALIDATE_INT);
        if ($intId === false || $intId <= 0) {
            $this->failure("Qrcode not found", $async);
        }
        $this->deleteQrcodes([(int)$intId], $async);
    }

    /**
     * Safely deletes multiple QR code database records in chunks and removes their image files using staged deletion.
     *
     * @param array $ids List of QR code IDs to delete.
     * @param bool $async Whether the deletion request is asynchronous (throws RuntimeException on failure).
     * @param array|null $prefetchedRows Optional prefetched database rows to avoid a second SELECT query.
     * @return void
     */
    public function deleteQrcodes(array $ids, bool $async = false, ?array $prefetchedRows = null): void {
        $validIds = [];
        foreach ($ids as $id) {
            $intId = filter_var($id, FILTER_VALIDATE_INT);
            if ($intId !== false && $intId > 0) {
                $validIds[] = (int)$intId;
            }
        }
        $validIds = array_values(array_unique($validIds));

        if (empty($validIds)) {
            if (!$async) {
                $this->failure('QR code not found.');
            }
            return;
        }

        $rows = ($prefetchedRows !== null) ? $prefetchedRows : $this->getQrcodesByIds($validIds);
        if (empty($rows)) {
            if (!$async) {
                $this->failure('QR code not found.');
            }
            return;
        }

        $rowsById = [];
        $existingIds = [];
        foreach ($rows as $row) {
            if (isset($row['id'])) {
                $rowId = filter_var($row['id'], FILTER_VALIDATE_INT);
                if ($rowId !== false && $rowId > 0) {
                    $rowId = (int)$rowId;
                    if (!isset($rowsById[$rowId])) {
                        $rowsById[$rowId] = $row;
                        $existingIds[] = $rowId;
                    }
                }
            }
        }

        if (empty($existingIds)) {
            if (!$async) {
                $this->failure('QR code not found.');
            }
            return;
        }

        $db = getDbInstance();
        foreach (array_chunk($existingIds, 500) as $chunk) {
            $stagedFiles = [];
            foreach ($chunk as $rowId) {
                $filePath = $this->resolveDiskFilePath($rowsById[$rowId]);
                if (isset($stagedFiles[$filePath])) {
                    continue;
                }
                if (file_exists($filePath) && is_file($filePath)) {
                    $stagedPath = $filePath . '.deleting.' . bin2hex(random_bytes(6));
                    if (!@rename($filePath, $stagedPath)) {
                        $this->restoreStagedFiles($stagedFiles);
                        $this->failure('Unable to stage QR code file for deletion.', $async);
                    }
                    $stagedFiles[$filePath] = $stagedPath;
                }
            }

            $status = false;
            try {
                $db->where('id', $chunk, 'IN');
                $status = (bool)$db->delete($this->table);
            } catch (\Throwable $e) {
                $status = false;
            }

            if (!$status) {
                if (!$this->restoreStagedFiles($stagedFiles)) {
                    $this->failure('Unable to delete qr code and failed to restore file.', $async);
                }
                $this->failure('Unable to delete qr code', $async);
            }

            $unlinkFailed = false;
            foreach ($stagedFiles as $stagedPath) {
                if (file_exists($stagedPath)) {
                    if (!@unlink($stagedPath)) {
                        $unlinkFailed = true;
                    }
                }
            }
            if ($unlinkFailed) {
                $this->failure('Unable to finalize deletion of QR code file.', $async);
            }
        }

        if (!$async) {
            $this->info('Qr code deleted successfully!');
        }
    }

    /**
     * Resolves the disk file path for a QR code record using stored qrcode name or sanitized fallback.
     *
     * @param array $qrcode Database row for the QR code.
     * @return string Full path on disk.
     */
    private function resolveDiskFilePath(array $qrcode): string {
        // SEC-06: Resolve disk file from stored unique qrcode filename or fallback to sanitized filename
        $diskName = !empty($qrcode['qrcode'])
            ? basename($qrcode['qrcode'])
            : ($this->sanitizeFilename($qrcode['filename'] ?? '') . '.' . preg_replace('/[^a-zA-Z0-9]/', '', strtolower($qrcode['format'] ?? 'png')));
        return SAVED_QRCODE_DIRECTORY . $diskName;
    }

    /**
     * Restores all staged .deleting.* files back to their original paths.
     *
     * @param array $stagedFiles Map of originalPath => stagedPath.
     * @return bool True if all staged files were restored successfully, false otherwise.
     */
    private function restoreStagedFiles(array $stagedFiles): bool {
        $allRestored = true;
        foreach ($stagedFiles as $originalPath => $stagedPath) {
            if (file_exists($stagedPath)) {
                if (!@rename($stagedPath, $originalPath)) {
                    $allRestored = false;
                }
            }
        }
        return $allRestored;
    }

    /**
     * Cleans up temporary uploaded logo file if present on disk.
     *
     * @return void
     */
    private function cleanupUploadedLogo(): void {
        if ($this->uploadedLogoPath !== null && file_exists($this->uploadedLogoPath)) {
            @unlink($this->uploadedLogoPath);
            $this->uploadedLogoPath = null;
        }
    }

    /**
     * Sets a session failure flash message and redirects to the target listing URL,
     * or throws a RuntimeException when called in async mode.
     *
     * @param string $message The failure message to display.
     * @param bool $async Whether to throw a RuntimeException instead of redirecting.
     * @return void
     */
    private function failure(string $message, bool $async = false, array $fieldErrors = []): void {
        $this->cleanupUploadedLogo();
        if ($async) {
            throw new \RuntimeException($message, 500);
        }
        if ($this->recoveryFormKey !== null && $this->recoveryRedirectUrl !== null && function_exists('flashFormRecovery')) {
            $generalError = empty($fieldErrors) ? $message : null;
            flashFormRecovery(
                $this->recoveryFormKey,
                $_POST ?? [],
                $fieldErrors,
                $this->recoveryActiveTab,
                $generalError
            );
            header('Location: ' . $this->recoveryRedirectUrl);
            exit();
        }
        withSessionWrite(function () use ($message) {
            $_SESSION['failure'] = $message;
        });
        header('Location: ' . $this->redirect_url);
        exit();
    }

    /**
     * Sets a session success flash message and redirects to the target listing URL.
     *
     * @param string $message The success message to display.
     * @return void
     */
    private function success(string $message): void {
        $this->cleanupUploadedLogo();
        withSessionWrite(function () use ($message) {
            $_SESSION['success'] = $message;
        });
        header('Location: ' . $this->redirect_url);
        exit();
    }

    /**
     * Sets a session info flash message and redirects to the target listing URL.
     *
     * @param string $message The information message to display.
     * @return void
     */
    private function info(string $message): void {
        withSessionWrite(function () use ($message) {
            $_SESSION['info'] = $message;
        });
        header('Location: ' . $this->redirect_url);
        exit();
    }
}

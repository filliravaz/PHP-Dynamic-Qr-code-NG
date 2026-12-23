<?php
require_once 'config/config.php';

class Qrcode {
    private string $table;
    private string $redirect_url;
    private ?string $recoveryFormKey = null;
    private ?string $recoveryRedirectUrl = null;
    private ?string $recoveryActiveTab = null;

    public function setFormRecoveryContext(?string $formKey, ?string $redirectUrl, ?string $activeTab = null): void {
        $this->recoveryFormKey = $formKey;
        $this->recoveryRedirectUrl = $redirectUrl;
        $this->recoveryActiveTab = $activeTab;
    }

    /**
     *
     */
    public function __construct($type) {
        if($type === "static") {
            $this->table = "static_qrcodes";
            $this->redirect_url = "static_qrcodes.php";
        } else if($type === "dynamic") {
            $this->table = "dynamic_qrcodes";
            $this->redirect_url = "dynamic_qrcodes.php";
        } else {
            $this->redirect_url = "index.php";
            $this->failure("Type not allowed");
        }
    }

    /**
     *
     */
    public function __destruct()
    {
    }

    public function sanitizeFilename(string $filename): string {
        $clean = basename(trim($filename));
        $clean = preg_replace('/[^a-zA-Z0-9_\-\s]/', '', $clean);
        $clean = preg_replace('/\s+/', ' ', $clean);
        return trim($clean) !== '' ? trim($clean) : 'qrcode_' . time();
    }

    public function getSafeFilePath(string $filename, string $ext): string {
        $safeName = $this->sanitizeFilename($filename);
        $safeExt = preg_replace('/[^a-zA-Z0-9]/', '', strtolower($ext));
        return SAVED_QRCODE_DIRECTORY . $safeName . '.' . $safeExt;
    }

    public function getQrcode($id) {
        $intId = is_bool($id) ? false : filter_var($id, FILTER_VALIDATE_INT);
        if ($intId === false || $intId <= 0) {
            $this->failure("Qrcode not found");
        }

        $db = getDbInstance();

        $db->where('id', (int)$intId);
        $result = $db->getOne($this->table);

        if($result !== NULL)
            return $result;
        else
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
     * Set option for qr code like:
     * Error Correction Level, size (default = 100), foreground, background
     * return array of values
     */
    private function setOptions($input_data) {
        $errorCorrectionLevel = 'L';

        if (isset($input_data['level']) && in_array($input_data['level'], array('L','M','Q','H')))
            $errorCorrectionLevel = $input_data['level'];
      
        $size = 100;
        if (isset($input_data['size']))
            $size = min(max((int)$input_data['size'], 100), 1000);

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

        //$logo = $_POST['optionlogo'];
           
        return array(
            "errorCorrectionLevel" => $errorCorrectionLevel,
            "size" => $size,
            "foreground" => $foreground,
            "background" => $background,
            //"optionlogo" => $logo,
        );
    }
    
    /**
     * Add qr code
     * Check out http://goqr.me/api/ for more information
     * We save the file obtained with the chosen name and in the selected folder
     * We save into db the url of qrcode image
     */
    public function addQrcode($input_data, $data_to_db, $data_to_qrcode) {
        $options = $this->setOptions($input_data);

        $allowedFormats = ['png', 'gif', 'jpg', 'jpeg', 'svg', 'eps'];
        $format = strtolower(trim($data_to_db['format'] ?? 'png'));
        if (!in_array($format, $allowedFormats, true)) {
            $this->failure("Invalid image format requested.");
        }
        $data_to_db['format'] = $format;
        $data_to_db['filename'] = $this->sanitizeFilename($data_to_db['filename']);
        // SEC-06: Use unique internal identifier for disk storage to prevent collisions and namespace squatting
        $diskIdentifier = bin2hex(random_bytes(16));
        $data_to_db['qrcode'] = $diskIdentifier . '.' . $format;
        $filename = SAVED_QRCODE_DIRECTORY . $data_to_db['qrcode'];

        // Define explicitly so the flow below never depends on failure() exiting.
        $last_id = false;
        $db = null;

        $queryParams = [
            'data' => urldecode($data_to_qrcode),
            'size' => $options['size'] . 'x' . $options['size'],
            'ecc' => $options['errorCorrectionLevel'],
            'margin' => '0',
            'color' => $options['foreground'],
            'bgcolor' => $options['background'],
            'qzone' => '2',
            'format' => $data_to_db['format']
        ];
        $url = 'https://api.qrserver.com/v1/create-qr-code/?' . http_build_query($queryParams);

        $ctx = stream_context_create([
            'http' => [
                'timeout' => 10
            ]
        ]);
        $content = @file_get_contents($url, false, $ctx);
        if ($content === false) {
            $this->failure("Failed to retrieve QR code from external service.");
            return;
        }

        // Never persist an unvalidated third-party response under saved_qrcode/.
        if (!$this->isValidExternalImage($content, $data_to_db['format'])) {
            error_log('External QR service returned unexpected content for format ' . $data_to_db['format']);
            $this->failure("External QR service returned an invalid image.");
            return;
        }

        try {
            $dir = dirname($filename);
            if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
                $this->failure("Failed to create QR code storage directory.");
                return;
            }
            if (@file_put_contents($filename, $content) === false) {
                if (file_exists($filename)) {
                    @unlink($filename);
                }
                $this->failure("Failed to save QR code image.");
                return;
            }
        } catch (Throwable $e) {
            if (file_exists($filename)) {
                @unlink($filename);
            }
            error_log(sprintf('External QR code save failure [%s]: %s in %s:%d', get_class($e), $e->getMessage(), $e->getFile(), $e->getLine()));
            $this->failure('Unable to save the generated QR code right now. Please try again.');
            return;
        }

        // If you want you can customi<e qr code with logo
        //$this->addLogo($data_to_db['qrcode'], $options['optionlogo']);

        $db = getDbInstance();
        $last_id = $db->insert($this->table, $data_to_db);

        if ($last_id) {
            $this->success('Qr code added successfully!');
        } else {
            if (file_exists($filename)) {
                @unlink($filename);
            }
            error_log('Insert failed: ' . ($db !== null ? $db->getLastError() : 'no database handle'));
            $this->failure('Failed to create QR code.');
        }
    }

    /**
     * Validate that a response from the external QR API matches the requested format.
     * Raster/EPS formats are checked by magic bytes; SVG must be a plain <svg> document
     * without scripts, event handlers, foreign objects or external references.
     */
    private function isValidExternalImage(string $content, string $format): bool {
        if ($content === '' || strlen($content) > 5 * 1024 * 1024) {
            return false;
        }

        switch ($format) {
            case 'png':
                return strncmp($content, "\x89PNG\r\n\x1a\n", 8) === 0;
            case 'gif':
                return strncmp($content, 'GIF87a', 6) === 0 || strncmp($content, 'GIF89a', 6) === 0;
            case 'jpg':
            case 'jpeg':
                return strncmp($content, "\xFF\xD8\xFF", 3) === 0;
            case 'eps':
                return strncmp($content, '%!PS', 4) === 0;
            case 'svg':
                if (!preg_match('/^\s*(<\?xml[^>]*\?>\s*)?(<!--.*?-->\s*)*(<!DOCTYPE[^>\[]*>\s*)?<svg[\s>]/is', $content)) {
                    return false;
                }
                if (stripos($content, '<!ENTITY') !== false || stripos($content, '<![CDATA[') !== false) {
                    return false;
                }
                // Pre-filter: reject external stylesheet imports or CSS url(...) references anywhere in markup
                if (preg_match('/@import\b|\burl\s*\(/i', $content)) {
                    return false;
                }
                // Inspect all <style> text blocks and style="..." attributes for unsafe CSS
                if (preg_match_all('/<style\b[^>]*>(.*?)<\/style>/is', $content, $styleBlocks)) {
                    foreach ($styleBlocks[1] as $block) {
                        if ($this->isUnsafeCss($block)) {
                            return false;
                        }
                    }
                }
                if (preg_match_all('/\sstyle\s*=\s*["\']([^"\']*)["\']/is', $content, $styleAttrs)) {
                    foreach ($styleAttrs[1] as $attrVal) {
                        if ($this->isUnsafeCss($attrVal)) {
                            return false;
                        }
                    }
                }
                // Inspect markup only: the vendor echoes the (escaped) QR payload as text in
                // <desc>/<title>, which must not cause false positives.
                if (!preg_match_all('/<[^>]*>/', $content, $tags)) {
                    return false;
                }
                $forbiddenTag = '/^<\s*\/?\s*(script|foreignObject|iframe|object|embed|use|image|a|animate|set|handler|listener)\b/i';
                $forbiddenAttr = '/\s(on[a-z]+|href|xlink:href|src)\s*=|javascript:|data:/i';
                foreach ($tags[0] as $tag) {
                    if (preg_match($forbiddenTag, $tag) || preg_match($forbiddenAttr, $tag)) {
                        return false;
                    }
                }

                // Additionally parse the XML to inspect actual elements and attributes
                if (class_exists('DOMDocument')) {
                    $prevErrors = libxml_use_internal_errors(true);
                    try {
                        $dom = new DOMDocument();
                        if (!$dom->loadXML($content, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR)) {
                            return false;
                        }

                        $root = $dom->documentElement;
                        if (!$root || strtolower($root->localName ?: $root->nodeName) !== 'svg') {
                            return false;
                        }

                        $forbiddenElements = [
                            'script', 'foreignobject', 'iframe', 'object', 'embed',
                            'use', 'image', 'a', 'animate', 'set', 'handler', 'listener'
                        ];

                        foreach ($dom->getElementsByTagName('*') as $el) {
                            $elName = strtolower($el->localName ?: $el->nodeName);
                            if (in_array($elName, $forbiddenElements, true)) {
                                return false;
                            }

                            // Inspect text content inside <style> elements for external URLs or @import
                            if ($elName === 'style' && $this->isUnsafeCss($el->textContent)) {
                                return false;
                            }

                            if ($el->hasAttributes()) {
                                foreach ($el->attributes as $attr) {
                                    $attrLocal = strtolower($attr->localName ?: $attr->nodeName);
                                    $attrNode = strtolower($attr->nodeName);

                                    if (str_starts_with($attrLocal, 'on') || str_starts_with($attrNode, 'on')) {
                                        return false;
                                    }

                                    if (in_array($attrLocal, ['href', 'src'], true) || in_array($attrNode, ['href', 'src', 'xlink:href'], true)) {
                                        return false;
                                    }

                                    // Inspect attribute values (specifically style attributes) for unsafe CSS or script URIs
                                    if ($this->isUnsafeCss($attr->value)) {
                                        return false;
                                    }

                                    $val = preg_replace('/[\x00-\x20\s]+/', '', strtolower(html_entity_decode($attr->value, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
                                    if (str_contains($val, 'javascript:') || str_contains($val, 'data:')) {
                                        return false;
                                    }
                                }
                            }
                        }
                    } finally {
                        libxml_clear_errors();
                        libxml_use_internal_errors($prevErrors);
                    }
                }

                return true;
            default:
                return false;
        }
    }

    /**
     * Inspect CSS content from a <style> tag or style attribute for external
     * references (@import, url()), executable expressions, or script protocols.
     */
    private function isUnsafeCss(string $css): bool {
        $clean = html_entity_decode($css, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // Strip CSS comments /* ... */
        $clean = preg_replace('/\/\*.*?\*\//s', '', $clean) ?? $clean;

        // Reject @import, expression(), behavior:, or -moz-binding:
        if (preg_match('/@import\b|expression\s*\(|behavior\s*:|-moz-binding\s*:/i', $clean)) {
            return true;
        }

        // Decode CSS hex escapes (e.g. \75\72\6c -> url) and character escapes
        $unescaped = preg_replace_callback('/\\\\([0-9a-fA-F]{1,6}\s?)/', function($m) {
            $code = hexdec(trim($m[1]));
            return ($code > 0 && $code < 0x110000) ? mb_chr($code, 'UTF-8') : '';
        }, $clean) ?? $clean;
        $unescaped = preg_replace('/\\\\(.)/s', '$1', $unescaped) ?? $unescaped;

        // Reject url(...) references, javascript:, and data: URIs
        if (preg_match('/\burl\s*\(/i', $unescaped) || preg_match('/javascript:|data:/i', $unescaped)) {
            return true;
        }

        return false;
    }
    
    /**
     * Edit qr code
     * 
     */
    public function editQrcode($input_data, $data_to_db) {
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

        if ($stat){
            $this->success('Qr code updated successfully!');
        }
        else {
            error_log('Update failed: ' . $db->getLastError());
            $this->failure('Failed to update QR code.');
        }
    }

    
    /**
     * Delete qr code
     * 
     */
    public function deleteQrcode($id, $async = false) {
        $intId = is_bool($id) ? false : filter_var($id, FILTER_VALIDATE_INT);
        if ($intId === false || $intId <= 0) {
            $this->failure("Qrcode not found", (bool)$async);
        }
        $this->deleteQrcodes([(int)$intId], (bool)$async);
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
     * Add logo
     * IMPORTANT: I do not recommend to use this option because there may be problems with the scanning of the qr code as some readers may not recognize the code
     */
    private function addLogo($src, $logo = 'none') {
        try
        {
            if($logo != 'none')
            {
                $logo = imagecreatefrompng($_SERVER['HTTP_HOST'].'/admin'.$logo);
                $QR = imagecreatefrompng(BASE_PATH.$src);
            
	            $QR_width = imagesx($QR);
	            $QR_height = imagesy($QR);
	
	            $logo_width = imagesx($logo);
	            $logo_height = imagesy($logo);
	
	            // Scale logo to fit in the QR Code
	            $logo_qr_width = $QR_width/3;
	            $scale = $logo_width/$logo_qr_width;
	            $logo_qr_height = $logo_height/$scale;
	            
	            // You can try also with imagecopymerge() with same arguments
	            imagecopyresampled($QR, $logo, $QR_width/3, $QR_height/3, 0, 0, $logo_qr_width, $logo_qr_height, $logo_width, $logo_height);
	    
	            //$output = Set directory for saving image;
	            header('Content-Type: image/png'); 
	            imagepng($QR /*, $output*/); 
                imagedestroy($QR);
            }
        }
        catch(Exception $e)
        {
            error_log(sprintf('QR logo processing failure [%s]: %s in %s:%d', get_class($e), $e->getMessage(), $e->getFile(), $e->getLine()));
            $this->failure('Unable to process the selected logo image. Please try a different image.');
        }
    }

    /**
     * Flash message Failure process
     */
    private function failure($message, $async = false, array $fieldErrors = []) {
        if ($async) {
            throw new \RuntimeException($message, 500);
        }
        if ($this->recoveryFormKey !== null && $this->recoveryRedirectUrl !== null && function_exists('flashFormRecovery')) {
            $generalError = empty($fieldErrors) ? (string)$message : null;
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
     * Flash message Success process
     */
    private function success($message) {
        withSessionWrite(function () use ($message) {
            $_SESSION['success'] = $message;
        });
        header('Location: ' . $this->redirect_url);
    	exit();
    }
    
    /**
     * Flash message Info process
     */
    private function info($message) {
        withSessionWrite(function () use ($message) {
            $_SESSION['info'] = $message;
        });
        header('Location: ' . $this->redirect_url);
    	exit();
    }

    public function debug($data) {
        echo '<pre>' . var_export($data, true) . '</pre>';
        exit();
    }
}
?>

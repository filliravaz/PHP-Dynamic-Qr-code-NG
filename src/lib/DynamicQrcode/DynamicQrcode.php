<?php
require_once 'config/config.php';

if (QRCODE_GENERATOR === "external-api.qrserver.com") {
    require_once BASE_PATH . '/lib/Qrcode/Qrcode.php';
} else {
    require_once BASE_PATH . '/lib/Qrcode/Qrcode-endroid.php';
}


class DynamicQrcode {
    private Qrcode $qrcode_instance;
    /**
     * DynamicQrcode constructor.
     * Initializes the underlying Qrcode generator instance for dynamic QR codes.
     */
    public function __construct() {
        $this->qrcode_instance = new Qrcode("dynamic");
    }

    /**
     * DynamicQrcode destructor.
     */
    public function __destruct() {
    }
    
    /**
     * Set friendly columns names to order tables entries
     * N.B. This function is called to generate the "list all" table
     */
    public function setOrderingValues()
    {
        $ordering = [
            'id' => 'ID',
            'id_owner' => 'Owner',
            'filename' => 'File Name',
            'identifier' => 'Identifier',
            'link' => 'Link',
            'qrcode' => 'Qr Code',
            'created_at' => 'Created at',
            'updated_at' => 'Updated at'
        ];

        return $ordering;
    }

    /**
     * Retrieves a dynamic QR code database record by its ID.
     *
     * @param int|string $id The QR code database identifier.
     * @return array The associative array containing QR code record data.
     */
    public function getQrcode($id) {
        $intId = is_bool($id) ? false : filter_var($id, FILTER_VALIDATE_INT);
        if ($intId === false || $intId <= 0) {
            $this->failure("Qrcode not found");
        }
        return $this->qrcode_instance->getQrcode((int)$intId);
    }

    /**
     * Retrieves multiple dynamic QR code database records by their IDs.
     *
     * @param array $ids List of QR code database identifiers.
     * @param int|null $ownerId Optional owner ID filter for non-superadmin users.
     * @return array List of matching QR code records.
     */
    public function getQrcodesByIds(array $ids, ?int $ownerId = null): array {
        return $this->qrcode_instance->getQrcodesByIds($ids, $ownerId);
    }
    
    /**
     * Add new dynamic QR code record and generate image.
     *
     * @param array $input_data Form input parameters including filename, link, and format.
     * @return void
     */
    public function addQrcode($input_data) {
        if ($_SESSION['type'] === 'super') {
            $data_to_db['id_owner'] = !empty($input_data['id_owner']) ? (int)$input_data['id_owner'] : NULL;
        } else {
            $data_to_db['id_owner'] = (int)$_SESSION['user_id'];
        }

        $rawLink = trim((string)($input_data['link'] ?? ''));
        $fieldErrors = [];
        if ($rawLink === '') {
            $fieldErrors['link'] = 'Destination Target URL is required.';
        } elseif (!isSafeRedirectUrl($rawLink)) {
            $fieldErrors['link'] = 'Invalid target URL. Only HTTP and HTTPS URLs without embedded credentials are allowed (e.g. https://example.com).';
        }
        if (trim((string)($input_data['filename'] ?? '')) === '') {
            $fieldErrors['filename'] = 'Filename is required.';
        }
        if (!empty($fieldErrors)) {
            $this->failureToForm('dynamic_add', 'dynamic_qrcode.php', $input_data, $fieldErrors);
        }

        $data_to_db['filename'] = $this->qrcode_instance->sanitizeFilename($input_data['filename']);
        $data_to_db['created_at'] = date('Y-m-d H:i:s');
        $data_to_db['link'] = $rawLink;
        $data_to_db['created_by'] = $_SESSION['user_id'];
        $data_to_db['format'] = strtolower(trim($input_data['format'] ?? 'png'));
        $data_to_db['identifier'] = bin2hex(random_bytes(8));

        $data_to_qrcode = READ_PATH.$data_to_db['identifier'];
        
        $this->qrcode_instance->setFormRecoveryContext('dynamic_add', 'dynamic_qrcode.php');
        $this->qrcode_instance->addQrcode($input_data, $data_to_db, $data_to_qrcode);
    }
    
    /**
     * Edit dynamic QR code metadata and update database record (BUG-01).
     *
     * @param array $input_data Form input parameters including id, filename, link, and state.
     * @return void
     */
    public function editQrcode($input_data) {
        $rawId = $input_data["id"] ?? null;
        $intId = is_bool($rawId) ? false : filter_var($rawId, FILTER_VALIDATE_INT);
        if ($intId === false || $intId <= 0) {
            $this->failure("Qrcode not found");
        }
        $input_data["id"] = (int)$intId;
        $existing = $this->getQrcode((int)$intId);
        if ($_SESSION['type'] !== 'super') {
            if (!isset($existing['id_owner']) || (int)$existing['id_owner'] !== (int)$_SESSION['user_id']) {
                $this->failure("You cannot edit this qrcode because it belongs to another user");
            }
            $data_to_db['id_owner'] = (int)$_SESSION['user_id'];
        } else {
            $data_to_db['id_owner'] = !empty($input_data['id_owner']) ? (int)$input_data['id_owner'] : NULL;
        }

        $editRedirect = 'dynamic_qrcode.php?' . http_build_query([
            'id' => (int)$intId,
            'edit' => 'true',
        ]);
        $rawLink = trim((string)($input_data['link'] ?? ''));
        $fieldErrors = [];
        if ($rawLink === '') {
            $fieldErrors['link'] = 'URL is required.';
        } elseif (!isSafeRedirectUrl($rawLink)) {
            $fieldErrors['link'] = 'Invalid target URL. Only HTTP and HTTPS URLs without embedded credentials are allowed (e.g. https://example.com).';
        }
        if (trim((string)($input_data['filename'] ?? '')) === '') {
            $fieldErrors['filename'] = 'Filename is required.';
        }
        if (!empty($fieldErrors)) {
            $this->failureToForm('dynamic_edit', $editRedirect, $input_data, $fieldErrors);
        }

        $data_to_db['filename'] = $this->qrcode_instance->sanitizeFilename($input_data['filename']);
        $data_to_db['updated_at'] = date('Y-m-d H:i:s');
        $data_to_db['link'] = $rawLink;
        $data_to_db['state'] = in_array($input_data['state'] ?? 'enable', ['enable', 'disable'], true) ? $input_data['state'] : 'enable';

        $this->qrcode_instance->setFormRecoveryContext('dynamic_edit', $editRedirect);
        $this->qrcode_instance->editQrcode($input_data, $data_to_db);
    }

    
    /**
     * Delete dynamic QR code record and underlying image file.
     *
     * @param int|string $id QR code identifier.
     * @param bool $async Whether to suppress user redirect on asynchronous deletion.
     * @return void
     */
    public function deleteQrcode($id, $async = false) {
        $intId = is_bool($id) ? false : filter_var($id, FILTER_VALIDATE_INT);
        if ($intId === false || $intId <= 0) {
            $this->failure("Qrcode not found", (bool)$async);
        }
        $this->deleteQrcodes([(int)$intId], (bool)$async);
    }

    /**
     * Delete multiple dynamic QR code records and their underlying image files in batches.
     *
     * @param array $ids List of QR code identifiers.
     * @param bool $async Whether to suppress user redirect on asynchronous deletion.
     * @return void
     */
    public function deleteQrcodes(array $ids, bool $async = false): void {
        $role = $_SESSION['type'] ?? '';
        if ($role !== 'super' && $role !== 'admin') {
            $this->failure("Unauthorized", $async);
        }

        $validIds = [];
        foreach ($ids as $id) {
            $intId = filter_var($id, FILTER_VALIDATE_INT);
            if ($intId !== false && $intId > 0) {
                $validIds[] = (int)$intId;
            }
        }
        $validIds = array_values(array_unique($validIds));

        if ($role === 'super') {
            $this->qrcode_instance->deleteQrcodes($validIds, $async);
            return;
        }

        if (empty($validIds)) {
            if (!$async) {
                $this->failure("You cannot delete this qrcode", $async);
            }
            return;
        }

        $rows = $this->qrcode_instance->getQrcodesByIds($validIds);
        $rowsById = [];
        foreach ($rows as $row) {
            if (isset($row['id'])) {
                $rowsById[(int)$row['id']] = $row;
            }
        }

        $userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
        foreach ($validIds as $requestedId) {
            if (!isset($rowsById[$requestedId]) || !isset($rowsById[$requestedId]['id_owner'])) {
                $this->failure("You cannot delete this qrcode", $async);
            }
            if ((int)$rowsById[$requestedId]['id_owner'] !== $userId) {
                $this->failure("You cannot delete this qrcode because it's of another user", $async);
            }
        }

        $this->qrcode_instance->deleteQrcodes($validIds, $async, $rows);
    }


    /**
     * Flash PRG form recovery payload and redirect back to the originating dynamic QR form.
     *
     * @param string                $formKey     Logical form key ('dynamic_add' or 'dynamic_edit').
     * @param string                $redirectUrl Target form URL.
     * @param array<string, mixed>  $oldInput    Submitted form input to preserve.
     * @param array<string, string> $fieldErrors Field-level validation errors.
     * @param string|null           $generalError Optional general error message.
     * @return never
     */
    private function failureToForm(
        string $formKey,
        string $redirectUrl,
        array $oldInput,
        array $fieldErrors = [],
        ?string $generalError = null
    ): void {
        flashFormRecovery($formKey, $oldInput, $fieldErrors, null, $generalError);
        header('Location: ' . $redirectUrl);
        exit();
    }

    /**
     * Flash message Failure process
     */
    private function failure($message, $async = false) {
        if ($async) {
            throw new \RuntimeException($message, 403);
        }
        withSessionWrite(function () use ($message) {
            $_SESSION['failure'] = $message;
        });
        header('Location: dynamic_qrcodes.php');
    	exit();
    }
    
    /**
     * Flash message Success process
     */
    private function success($message) {
        withSessionWrite(function () use ($message) {
            $_SESSION['success'] = $message;
        });
        header('Location: dynamic_qrcodes.php');
    	exit();
    }
    
    /**
     * Flash message Info process
     */
    private function info($message) {
        withSessionWrite(function () use ($message) {
            $_SESSION['info'] = $message;
        });
        header('Location: dynamic_qrcodes.php');
    	exit();
    }

    /**
     * Dumps debug data and terminates script execution.
     *
     * @param mixed $data Data to inspect.
     * @return void
     */
    private function debug($data) {
        if (defined('TYPE') && in_array(strtolower(TYPE), ['dev', 'development', 'debug'], true)) {
            echo '<pre>' . htmlspecialchars(var_export($data, true), ENT_QUOTES, 'UTF-8') . '</pre>';
        }
        exit();
    }
}
?>

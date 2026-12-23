<?php
require_once 'config/config.php';

if (QRCODE_GENERATOR === "external-api.qrserver.com") {
    require_once BASE_PATH . '/lib/Qrcode/Qrcode.php';
} else {
    require_once BASE_PATH . '/lib/Qrcode/Qrcode-endroid.php';
}

abstract class AbstractQrcodeModel {
    protected Qrcode $qrcode_instance;

    /**
     * AbstractQrcodeModel constructor.
     * Initializes the underlying Qrcode generator instance for the given QR code type.
     *
     * @param string $type QR code model type ("dynamic" or "static").
     */
    public function __construct(string $type) {
        $this->qrcode_instance = new Qrcode($type);
    }

    /**
     * AbstractQrcodeModel destructor.
     */
    public function __destruct() {
    }

    /**
     * Return the relative page filename used for flash message redirects.
     *
     * @return string Redirect target filename (e.g. "dynamic_qrcodes.php" or "static_qrcodes.php").
     */
    abstract protected function getRedirectPage(): string;

    /**
     * Retrieves a QR code database record by its ID.
     *
     * @param int|string $id The QR code database identifier.
     * @return array The associative array containing QR code record data.
     */
    public function getQrcode($id) {
        $intId = $this->validatePositiveIntId($id);
        return $this->qrcode_instance->getQrcode($intId);
    }

    /**
     * Retrieves multiple QR code database records by their IDs.
     *
     * @param array $ids List of QR code database identifiers.
     * @param int|null $ownerId Optional owner ID filter for non-superadmin users.
     * @return array List of matching QR code records.
     */
    public function getQrcodesByIds(array $ids, ?int $ownerId = null): array {
        return $this->qrcode_instance->getQrcodesByIds($ids, $ownerId);
    }

    /**
     * Delete a QR code record and its underlying generated image file.
     *
     * @param int|string $id QR code identifier.
     * @param bool $async Whether to suppress user redirect on asynchronous deletion.
     * @return void
     */
    public function deleteQrcode($id, $async = false) {
        $intId = $this->validatePositiveIntId($id, (bool)$async);
        $this->deleteQrcodes([$intId], (bool)$async);
    }

    /**
     * Delete multiple QR code records and their underlying generated image files in batches.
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
     * Validate that a QR code identifier is a positive integer.
     *
     * @param mixed $id Raw identifier input.
     * @param bool $async Whether failure should throw instead of redirecting.
     * @return int Validated positive integer ID.
     */
    protected function validatePositiveIntId($id, bool $async = false): int {
        $intId = is_bool($id) ? false : filter_var($id, FILTER_VALIDATE_INT);
        if ($intId === false || $intId <= 0) {
            $this->failure("Qrcode not found", $async);
        }
        return (int)$intId;
    }

    /**
     * Resolve the owner ID to persist for create/edit operations based on the current session role.
     *
     * @param array $input_data Request input containing an optional id_owner value.
     * @return int|null Resolved owner user ID or null when unassigned by a superadmin.
     */
    protected function resolveOwnerId(array $input_data): ?int {
        if (($_SESSION['type'] ?? '') === 'super') {
            return !empty($input_data['id_owner']) ? (int)$input_data['id_owner'] : NULL;
        }
        return (int)$_SESSION['user_id'];
    }

    /**
     * Validate edit ID, enforce edit ownership rules, and initialize the database payload with id_owner.
     *
     * @param array $input_data Form input parameters (passed by reference so id is normalized to int).
     * @return array Initial database update payload containing id_owner.
     */
    protected function prepareEditData(array &$input_data): array {
        $intId = $this->validatePositiveIntId($input_data["id"] ?? null);
        $input_data["id"] = $intId;
        $existing = $this->getQrcode($intId);
        if (($_SESSION['type'] ?? '') !== 'super') {
            if (!isset($existing['id_owner']) || (int)$existing['id_owner'] !== (int)($_SESSION['user_id'] ?? 0)) {
                $this->failure("You cannot edit this qrcode because it belongs to another user");
            }
            return ['id_owner' => (int)($_SESSION['user_id'] ?? 0)];
        }
        return ['id_owner' => $this->resolveOwnerId($input_data)];
    }

    /**
     * Flash message Failure process
     */
    protected function failure($message, $async = false) {
        if ($async) {
            throw new \RuntimeException($message, 403);
        }
        withSessionWrite(function () use ($message) {
            $_SESSION['failure'] = $message;
        });
        header('Location: ' . $this->getRedirectPage());
        exit();
    }

    /**
     * Flash message Success process
     */
    protected function success($message) {
        withSessionWrite(function () use ($message) {
            $_SESSION['success'] = $message;
        });
        header('Location: ' . $this->getRedirectPage());
        exit();
    }

    /**
     * Flash message Info process
     */
    protected function info($message) {
        withSessionWrite(function () use ($message) {
            $_SESSION['info'] = $message;
        });
        header('Location: ' . $this->getRedirectPage());
        exit();
    }
}
?>

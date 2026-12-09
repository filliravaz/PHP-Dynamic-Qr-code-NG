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
        return $this->qrcode_instance->getQrcode($id);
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

        $rawLink = trim($input_data['link'] ?? '');
        if (!isSafeRedirectUrl($rawLink)) {
            $this->failure("Invalid target URL. Only HTTP and HTTPS URLs without embedded credentials are allowed.");
        }

        $data_to_db['filename'] = $this->qrcode_instance->sanitizeFilename($input_data['filename']);
        $data_to_db['created_at'] = date('Y-m-d H:i:s');
        $data_to_db['link'] = $rawLink;
        $data_to_db['created_by'] = $_SESSION['user_id'];
        $data_to_db['format'] = strtolower(trim($input_data['format'] ?? 'png'));
        $data_to_db['identifier'] = bin2hex(random_bytes(8));
        $data_to_db['qrcode'] = $data_to_db['filename'].'.'.$data_to_db['format'];

        $data_to_qrcode = READ_PATH.$data_to_db['identifier'];
        
        $this->qrcode_instance->addQrcode($input_data, $data_to_db, $data_to_qrcode);
    }
    
    /**
     * Edit dynamic QR code metadata and update database record (BUG-01).
     *
     * @param array $input_data Form input parameters including id, filename, link, and state.
     * @return void
     */
    public function editQrcode($input_data) {
        $existing = $this->getQrcode($input_data["id"]);
        if ($_SESSION['type'] !== 'super') {
            if (!isset($existing['id_owner']) || (int)$existing['id_owner'] !== (int)$_SESSION['user_id']) {
                $this->failure("You cannot edit this qrcode because it belongs to another user");
            }
            $data_to_db['id_owner'] = (int)$_SESSION['user_id'];
        } else {
            $data_to_db['id_owner'] = !empty($input_data['id_owner']) ? (int)$input_data['id_owner'] : NULL;
        }

        $rawLink = trim($input_data['link'] ?? '');
        if (!isSafeRedirectUrl($rawLink)) {
            $this->failure("Invalid target URL. Only HTTP and HTTPS URLs without embedded credentials are allowed.");
        }

        $data_to_db['filename'] = $this->qrcode_instance->sanitizeFilename($input_data['filename']);
        $data_to_db['updated_at'] = date('Y-m-d H:i:s');
        $data_to_db['link'] = $rawLink;
        $data_to_db['state'] = in_array($input_data['state'], ['enable', 'disable'], true) ? $input_data['state'] : 'enable';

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
        if($_SESSION['type'] === "super") {
            $this->qrcode_instance->deleteQrcode($id, $async);
        } else if ($_SESSION['type'] === "admin") {
            $qrcode = $this->getQrcode($id);

            if(!isset($qrcode["id_owner"]))
                $this->failure("You cannot delete this qrcode", $async);

            require_once BASE_PATH . '/lib/Users/Users.php';
            $users = new Users();
            $user = $users->getUser($_SESSION['user_id']);

            if(isset($user['id']) && (int)$user["id"] === (int)$qrcode["id_owner"])
                $this->qrcode_instance->deleteQrcode($id, $async);
            else
                $this->failure("You cannot delete this qrcode because it's of another user", $async);
        } else {
            $this->failure("Unauthorized", $async);
        }
    }


    /**
     * Flash message Failure process
     */
    private function failure($message, $async = false) {
        if ($async) {
            throw new \RuntimeException($message, 403);
        }
        $_SESSION['failure'] = $message;
        header('Location: dynamic_qrcodes.php');
    	exit();
    }
    
    /**
     * Flash message Success process
     */
    private function success($message) {
        $_SESSION['success'] = $message;
        header('Location: dynamic_qrcodes.php');
    	exit();
    }
    
    /**
     * Flash message Info process
     */
    private function info($message) {
        $_SESSION['info'] = $message;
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

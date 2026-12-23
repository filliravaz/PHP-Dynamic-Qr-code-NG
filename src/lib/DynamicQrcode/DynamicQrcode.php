<?php
require_once 'config/config.php';
require_once BASE_PATH . '/lib/Qrcode/AbstractQrcodeModel.php';


class DynamicQrcode extends AbstractQrcodeModel {
    /**
     * DynamicQrcode constructor.
     * Initializes the underlying Qrcode generator instance for dynamic QR codes.
     */
    public function __construct() {
        parent::__construct("dynamic");
    }

    /**
     * Return the redirect page for dynamic QR code flash messages.
     *
     * @return string
     */
    protected function getRedirectPage(): string {
        return 'dynamic_qrcodes.php';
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
     * Add new dynamic QR code record and generate image.
     *
     * @param array $input_data Form input parameters including filename, link, and format.
     * @return void
     */
    public function addQrcode($input_data) {
        $data_to_db['id_owner'] = $this->resolveOwnerId($input_data);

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
        $data_to_db = $this->prepareEditData($input_data);
        $intId = (int)$input_data['id'];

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
}
?>

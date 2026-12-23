<?php
/**
 * Regression tests for StaticQrcode::cryptoQrcode() currency allowlist and wallet address validation.
 *
 * Verifies that:
 * 1. Valid Ethereum (including EIP-55 checksummed), Solana, and Monero (standard, subaddress, integrated)
 *    addresses generate exact expected payment URIs while preserving case sensitivity.
 * 2. Addresses containing query/fragment delimiters (?, &, #) or invalid formats are rejected with a
 *    failure flash message and never reach Qrcode::addQrcode().
 * 3. Unknown/unsupported currencies (e.g. 'unknown', 'bitcoin', empty) are rejected with
 *    'Invalid cryptocurrency selected.' and never reach Qrcode::addQrcode().
 */

declare(strict_types=1);

function assertTrue(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

function runPhpSubprocess(string $code): array
{
    $cmd = [PHP_BINARY, '-r', $code];
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $proc = proc_open($cmd, $descriptors, $pipes);
    assertTrue(is_resource($proc), 'Failed to start PHP subprocess');
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($proc);
    return ['code' => $exitCode, 'stdout' => $stdout, 'stderr' => $stderr];
}

$repoRoot = realpath(__DIR__ . '/..');
$stubDir = sys_get_temp_dir() . '/crypto_qr_test_stub_' . bin2hex(random_bytes(4));
mkdir($stubDir . '/config', 0700, true);
mkdir($stubDir . '/lib/ICS', 0700, true);
mkdir($stubDir . '/lib/vCard', 0700, true);
mkdir($stubDir . '/lib/Qrcode', 0700, true);

file_put_contents($stubDir . '/lib/ICS/ICS.php', "<?php\n");
file_put_contents($stubDir . '/lib/vCard/vCard.php', "<?php\n");
file_put_contents($stubDir . '/lib/Qrcode/AbstractQrcodeModel.php', '<?php require_once ' . var_export(dirname(__DIR__) . '/src/lib/Qrcode/AbstractQrcodeModel.php', true) . ';');
file_put_contents($stubDir . '/lib/Qrcode/Qrcode.php', <<<'PHP'
<?php
class Qrcode {
    public static array $recordedCalls = [];

    public function __construct($type = 'static') {}

    public function sanitizeFilename($name) {
        return (string)$name;
    }

    public function setFormRecoveryContext(...$args): void {}
    public function addQrcode($input_data, $data_to_db, $data_to_qrcode) {
        self::$recordedCalls[] = [
            'input_data' => $input_data,
            'data_to_db' => $data_to_db,
            'data_to_qrcode' => $data_to_qrcode,
            'decoded_payload' => urldecode($data_to_qrcode),
        ];
    }
}
PHP
);

file_put_contents($stubDir . '/config/config.php', <<<'PHP'
<?php
if (!defined('BASE_PATH')) {
    define('BASE_PATH', getenv('TEST_STUB_BASE_PATH'));
}
if (!defined('QRCODE_GENERATOR')) {
    define('QRCODE_GENERATOR', 'external-api.qrserver.com');
}
if (!function_exists('withSessionWrite')) {
    function withSessionWrite(callable $callback): void {
        $callback();
    }
}
PHP
);

register_shutdown_function(function () use ($stubDir) {
    @unlink($stubDir . '/config/config.php');
    @unlink($stubDir . '/lib/ICS/ICS.php');
    @unlink($stubDir . '/lib/vCard/vCard.php');
    @unlink($stubDir . '/lib/Qrcode/Qrcode.php');
    @unlink($stubDir . '/lib/Qrcode/AbstractQrcodeModel.php');
    @rmdir($stubDir . '/config');
    @rmdir($stubDir . '/lib/ICS');
    @rmdir($stubDir . '/lib/vCard');
    @rmdir($stubDir . '/lib/Qrcode');
    @rmdir($stubDir . '/lib');
    @rmdir($stubDir);
});

$invokeCryptoQrcode = function (string $currency, string $address, string $amount = '', string $message = '') use ($stubDir, $repoRoot): array {
    $code = sprintf(<<<'PHP'
set_include_path(%s . PATH_SEPARATOR . get_include_path());
putenv('TEST_STUB_BASE_PATH=' . %s);
$_SESSION = ['type' => 'super', 'user_id' => 1];
$_POST = ['filename' => 'test_crypto', 'format' => 'svg'];
require_once %s;
register_shutdown_function(function () {
    echo json_encode([
        'failure' => $_SESSION['failure'] ?? null,
        'calls' => Qrcode::$recordedCalls,
    ]);
});
$staticQr = new StaticQrcode();
$staticQr->cryptoQrcode(%s, %s, %s, %s);
PHP,
        var_export($stubDir, true),
        var_export($stubDir, true),
        var_export($repoRoot . '/src/lib/StaticQrcode/StaticQrcode.php', true),
        var_export($currency, true),
        var_export($address, true),
        var_export($amount, true),
        var_export($message, true)
    );
    $res = runPhpSubprocess($code);
    $decoded = json_decode($res['stdout'], true);
    assertTrue(
        is_array($decoded),
        "Subprocess did not emit valid JSON for currency='{$currency}', address='{$address}': stdout={$res['stdout']} stderr={$res['stderr']}"
    );
    return $decoded;
};

// --- 1. Valid cases (preserving EIP-55 and Base58 case sensitivity) ---

$ethChecksum = '0x5aAeb6053F3E94C9b9A09f33669435E7Ef1BeAed';
$solValid = '7xKXtg2CW87d97TXJSDpbD5jBkheTqA83TZRuJosgAsU';
$xmrStandard = '4' . 'A' . str_repeat('1', 93); // 95 chars
$xmrSubaddress = '8' . '8' . str_repeat('a', 93); // 95 chars
$xmrIntegrated = '4' . 'B' . str_repeat('Z', 104); // 106 chars

$validCases = [
    [
        'label' => 'Ethereum EIP-55 with amount and message',
        'currency' => 'ethereum',
        'address' => $ethChecksum,
        'amount' => '0.05',
        'message' => 'Invoice #1042',
        'expected' => 'ethereum:' . $ethChecksum . '?value=0.05e18&message=Invoice+%231042',
    ],
    [
        'label' => 'Ethereum alias (eth) without optional params',
        'currency' => 'ETH',
        'address' => '0x000000000000000000000000000000000000dEaD',
        'amount' => '',
        'message' => '',
        'expected' => 'ethereum:0x000000000000000000000000000000000000dEaD',
    ],
    [
        'label' => 'Solana with amount and message',
        'currency' => 'solana',
        'address' => $solValid,
        'amount' => '1.25',
        'message' => 'Coffee',
        'expected' => 'solana:' . $solValid . '?amount=1.25&message=Coffee',
    ],
    [
        'label' => 'Solana alias (sol) minimum 32 chars',
        'currency' => 'sol',
        'address' => str_repeat('9', 32),
        'amount' => '',
        'message' => '',
        'expected' => 'solana:' . str_repeat('9', 32),
    ],
    [
        'label' => 'Monero standard 95-char address with amount and message',
        'currency' => 'monero',
        'address' => $xmrStandard,
        'amount' => '0.5',
        'message' => 'Donation',
        'expected' => 'monero:' . $xmrStandard . '?tx_amount=0.5&tx_description=Donation',
    ],
    [
        'label' => 'Monero subaddress 95-char (8...)',
        'currency' => 'xmr',
        'address' => $xmrSubaddress,
        'amount' => '',
        'message' => '',
        'expected' => 'monero:' . $xmrSubaddress,
    ],
    [
        'label' => 'Monero integrated 106-char address (4...)',
        'currency' => 'monero',
        'address' => $xmrIntegrated,
        'amount' => '',
        'message' => '',
        'expected' => 'monero:' . $xmrIntegrated,
    ],
];

foreach ($validCases as $case) {
    $res = $invokeCryptoQrcode($case['currency'], $case['address'], $case['amount'], $case['message']);
    assertTrue($res['failure'] === null, "{$case['label']}: Expected no failure, got: " . var_export($res['failure'], true));
    assertTrue(count($res['calls']) === 1, "{$case['label']}: Expected exactly 1 Qrcode::addQrcode call");
    $actualUri = $res['calls'][0]['decoded_payload'];
    assertTrue(
        $actualUri === $case['expected'],
        "{$case['label']}: Expected URI '{$case['expected']}', got '{$actualUri}'"
    );
}

echo "OK: All valid Ethereum, Solana, and Monero cryptoQrcode cases passed.\n";

// --- 2. Invalid wallet address and injection rejection cases ---

$invalidAddressCases = [
    // Exact proof-of-concept query injection payload
    ['ethereum', '0x000000000000000000000000000000000000dead?marker_param=test&', '0.01', 'invoice', 'Invalid Ethereum wallet address.'],
    ['ethereum', '0x000000000000000000000000000000000000dead&extra=1', '', '', 'Invalid Ethereum wallet address.'],
    ['ethereum', '0x000000000000000000000000000000000000dead#fragment', '', '', 'Invalid Ethereum wallet address.'],
    ['ethereum', '0x1234', '', '', 'Invalid Ethereum wallet address.'],
    ['ethereum', '5aAeb6053F3E94C9b9A09f33669435E7Ef1BeAed', '', '', 'Invalid Ethereum wallet address.'],
    ['eth', '0xZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZ', '', '', 'Invalid Ethereum wallet address.'],

    // Solana delimiter injection and invalid base58/length
    ['solana', $solValid . '?amount=999', '', '', 'Invalid Solana wallet address.'],
    ['solana', $solValid . '&spl-token=evil', '', '', 'Invalid Solana wallet address.'],
    ['solana', $solValid . '#frag', '', '', 'Invalid Solana wallet address.'],
    ['solana', str_repeat('0', 32), '', '', 'Invalid Solana wallet address.'], // '0' not in Base58
    ['solana', str_repeat('O', 32), '', '', 'Invalid Solana wallet address.'], // 'O' not in Base58
    ['solana', str_repeat('I', 32), '', '', 'Invalid Solana wallet address.'], // 'I' not in Base58
    ['solana', str_repeat('l', 32), '', '', 'Invalid Solana wallet address.'], // 'l' not in Base58
    ['sol', str_repeat('1', 31), '', '', 'Invalid Solana wallet address.'],
    ['sol', str_repeat('1', 45), '', '', 'Invalid Solana wallet address.'],

    // Monero delimiter injection and invalid format/length
    ['monero', $xmrStandard . '?tx_amount=100', '', '', 'Invalid Monero wallet address.'],
    ['monero', $xmrStandard . '&tx_description=evil', '', '', 'Invalid Monero wallet address.'],
    ['monero', $xmrStandard . '#frag', '', '', 'Invalid Monero wallet address.'],
    ['monero', '5' . 'A' . str_repeat('1', 93), '', '', 'Invalid Monero wallet address.'], // wrong leading char
    ['monero', '4' . 'C' . str_repeat('1', 93), '', '', 'Invalid Monero wallet address.'], // invalid second char
    ['xmr', '4' . 'A' . str_repeat('1', 92), '', '', 'Invalid Monero wallet address.'], // too short (94)
    ['xmr', '4' . 'A' . str_repeat('1', 105), '', '', 'Invalid Monero wallet address.'], // too long (107)
];

foreach ($invalidAddressCases as [$currency, $address, $amount, $message, $expectedError]) {
    $res = $invokeCryptoQrcode($currency, $address, $amount, $message);
    assertTrue(
        $res['failure'] === $expectedError,
        "Expected failure '{$expectedError}' for currency='{$currency}', address='{$address}', got: " . var_export($res['failure'], true)
    );
    assertTrue(
        empty($res['calls']),
        "Expected Qrcode::addQrcode NOT to be called for invalid address '{$address}'"
    );
}

echo "OK: All invalid/injected wallet address cases were rejected.\n";

// --- 3. Unsupported cryptocurrency selector rejection cases ---

$invalidCurrencyCases = [
    ['unknown', 'custom-scheme:marker'],
    ['unknown', $ethChecksum],
    ['bitcoin', '1A1zP1eP5QGefi2DMPTfTL5SLmv7DivfNa'],
    ['javascript', 'alert(1)'],
    ['', $ethChecksum],
];

foreach ($invalidCurrencyCases as [$currency, $address]) {
    $res = $invokeCryptoQrcode($currency, $address);
    assertTrue(
        $res['failure'] === 'Invalid cryptocurrency selected.',
        "Expected 'Invalid cryptocurrency selected.' for currency='{$currency}', got: " . var_export($res['failure'], true)
    );
    assertTrue(
        empty($res['calls']),
        "Expected Qrcode::addQrcode NOT to be called for unsupported currency '{$currency}'"
    );
}

echo "OK: All unsupported cryptocurrency selector cases were rejected.\n";

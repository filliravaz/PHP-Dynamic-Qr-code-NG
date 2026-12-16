<?php
require_once __DIR__ . '/assets.php';

$resolvedPageTitle = (isset($pageTitle) && trim((string)$pageTitle) !== '')
    ? trim((string)$pageTitle) . ' - Qrcode Generator'
    : 'Qrcode Generator';
$resolvedPageAssets = (isset($pageAssets) && is_array($pageAssets)) ? $pageAssets : [];
?>
<meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta http-equiv="x-ua-compatible" content="ie=edge">
  <title><?php echo htmlspecialchars($resolvedPageTitle, ENT_QUOTES, 'UTF-8'); ?></title>

<?php echo renderPageStyles($resolvedPageAssets); ?>

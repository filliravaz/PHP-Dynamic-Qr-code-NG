<?php
if (!function_exists('formUniqueUid')) {
    require_once dirname(__DIR__) . '/helpers/helpers.php';
}
$presetEmblemLabelId = formUniqueUid('preset_emblem_label');
$presetEmblems = [
    'whatsapp'  => 'WhatsApp',
    'telegram'  => 'Telegram',
    'youtube'   => 'YouTube',
    'instagram' => 'Instagram',
    'x-twitter' => 'X (Twitter)',
    'linkedin'  => 'LinkedIn',
    'paypal'    => 'PayPal',
    'bitcoin'   => 'Bitcoin',
    'ethereum'  => 'Ethereum',
    'wifi'      => 'Wi-Fi',
    'link'      => 'Link',
    'phone'     => 'Phone',
    'email'     => 'Email',
];
?>
<div class="mt-2">
    <span id="<?php echo htmlspecialchars($presetEmblemLabelId, ENT_QUOTES, 'UTF-8'); ?>" class="text-sm font-weight-bold d-block mb-1">Or Pick Preset Emblem:</span>
    <input type="hidden" name="preset_logo"<?php echo !empty($presetLogoInputId) ? ' id="' . htmlspecialchars($presetLogoInputId, ENT_QUOTES, 'UTF-8') . '"' : ''; ?> class="input-preset-logo" value="">
    <div class="btn-group-toggle d-flex flex-wrap preset-logo-group" role="group" aria-labelledby="<?php echo htmlspecialchars($presetEmblemLabelId, ENT_QUOTES, 'UTF-8'); ?>">
        <button type="button" class="btn btn-xs btn-outline-secondary mr-1 mb-1 btn-preset-logo active" data-preset="" aria-pressed="true">
            <i class="fas fa-ban mr-1" aria-hidden="true"></i> None
        </button>
        <?php foreach ($presetEmblems as $presetKey => $presetLabel): ?>
        <button type="button" class="btn btn-xs btn-outline-secondary mr-1 mb-1 btn-preset-logo" data-preset="<?php echo htmlspecialchars($presetKey, ENT_QUOTES, 'UTF-8'); ?>" aria-pressed="false">
            <img src="dist/img/presets/<?php echo htmlspecialchars($presetKey, ENT_QUOTES, 'UTF-8'); ?>.svg" width="14" height="14" class="mr-1" alt="" aria-hidden="true"> <?php echo htmlspecialchars($presetLabel, ENT_QUOTES, 'UTF-8'); ?>
        </button>
        <?php endforeach; ?>
    </div>
</div>

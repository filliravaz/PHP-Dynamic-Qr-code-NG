<?php
if (!function_exists('formScopedId')) {
    require_once BASE_PATH . '/helpers/helpers.php';
}

$staticTabs = [
    ['type' => 'text',     'pane' => 'text',     'label' => 'Text',       'icon' => 'fas fa-align-left',       'partial' => 'text.php'],
    ['type' => 'email',    'pane' => 'email',    'label' => 'Email',      'icon' => 'far fa-envelope',         'partial' => 'email.php'],
    ['type' => 'phone',    'pane' => 'phone',    'label' => 'Phone',      'icon' => 'fas fa-phone-volume',     'partial' => 'phone.php'],
    ['type' => 'sms',      'pane' => 'sms',      'label' => 'Sms',        'icon' => 'far fa-comments',         'partial' => 'sms.php'],
    ['type' => 'whatsapp', 'pane' => 'whatsapp', 'label' => 'Whatsapp',   'icon' => 'fab fa-whatsapp',         'partial' => 'whatsapp.php'],
    ['type' => 'skype',    'pane' => 'skype',    'label' => 'Skype',      'icon' => 'fab fa-skype',            'partial' => 'skype.php'],
    ['type' => 'location', 'pane' => 'location', 'label' => 'Location',   'icon' => 'fas fa-map-marker-alt',   'partial' => 'location.php'],
    ['type' => 'vcard',    'pane' => 'vcard',    'label' => 'Vcard 4.0',  'icon' => 'far fa-address-card',     'partial' => 'vcard.php'],
    ['type' => 'mecard',   'pane' => 'mecard',   'label' => 'MeCard',     'icon' => 'fas fa-id-badge',         'partial' => 'mecard.php'],
    ['type' => 'event',    'pane' => 'event',    'label' => 'Event',      'icon' => 'fas fa-calendar-alt',     'partial' => 'event.php'],
    ['type' => 'bookmark', 'pane' => 'bookmark', 'label' => 'Bookmark',   'icon' => 'far fa-bookmark',         'partial' => 'bookmark.php'],
    ['type' => 'wifi',     'pane' => 'wifi',     'label' => 'Wifi',       'icon' => 'fas fa-wifi',             'partial' => 'wifi.php'],
    ['type' => 'paypal',   'pane' => 'paypal',   'label' => 'Paypal',     'icon' => 'fab fa-paypal',           'partial' => 'paypal.php'],
    ['type' => 'bitcoin',  'pane' => 'bitcoin',  'label' => 'Bitcoin',    'icon' => 'fab fa-bitcoin',          'partial' => 'bitcoin.php'],
    ['type' => 'crypto',   'pane' => 'crypto',   'label' => 'Crypto',     'icon' => 'fab fa-ethereum',         'partial' => 'crypto.php'],
    ['type' => 'sepa',     'pane' => 'sepa',     'label' => 'SEPA',       'icon' => 'fas fa-university',       'partial' => 'sepa.php'],
    ['type' => 'pix',      'pane' => 'pix',      'label' => 'Pix',        'icon' => 'fas fa-money-bill-wave',  'partial' => 'pix.php'],
    ['type' => 'telegram', 'pane' => 'telegram', 'label' => 'Telegram',   'icon' => 'fab fa-telegram',         'partial' => 'telegram.php'],
    ['type' => 'social',   'pane' => 'social',   'label' => 'Social',     'icon' => 'fas fa-share-alt',        'partial' => 'social.php'],
    ['type' => 'meeting',  'pane' => 'meeting',  'label' => 'Meeting',    'icon' => 'fas fa-video',            'partial' => 'meeting.php'],
    ['type' => 'medical',  'pane' => 'medical',  'label' => 'Medical ID', 'icon' => 'fas fa-first-aid',        'partial' => 'medical.php'],
    ['type' => '2fa',      'pane' => 'twofa',    'label' => '2FA',        'icon' => 'fa fa-key',               'partial' => '2fa.php'],
];

$validTabTypes = array_column($staticTabs, 'type');
$currentStaticType = (isset($activeStaticType) && is_string($activeStaticType) && in_array($activeStaticType, $validTabTypes, true))
    ? $activeStaticType
    : 'text';
?>
<fieldset>
    <div class="card card-primary card-outline card-outline-tabs">
            <div class="card-header p-0 border-bottom-0">
                <ul class="nav nav-tabs flex-wrap" role="tablist" aria-label="Static QR code types">
<?php foreach ($staticTabs as $tab): $isActiveTab = ($tab['type'] === $currentStaticType); ?>
<li class="nav-item" role="presentation"><a class="nav-link<?php echo $isActiveTab ? ' active' : ''; ?>" id="tab-<?php echo $tab['pane']; ?>" data-toggle="pill" href="#<?php echo $tab['pane']; ?>" data-qr-type="<?php echo $tab['type']; ?>" role="tab" aria-controls="<?php echo $tab['pane']; ?>" aria-selected="<?php echo $isActiveTab ? 'true' : 'false'; ?>" tabindex="<?php echo $isActiveTab ? '0' : '-1'; ?>"><?php echo htmlspecialchars($tab['label'], ENT_QUOTES, 'UTF-8'); ?> <i class="<?php echo $tab['icon']; ?>" aria-hidden="true"></i></a></li>
<?php endforeach; ?>
                </ul>
            </div>
              <div class="card-body">
                <form class="form" action="static_qrcode.php?type=<?php echo rawurlencode($currentStaticType); ?>" method="post" id="static_form" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>"/>
                    <?php echo renderRequiredFieldsLegend(); ?>
                    <?php echo renderActiveFormRecoveryAlert('generating your QR code'); ?>
                    <?php echo renderLiveAlertContainer('static-form-error-summary', 'alert', 'form-validation-summary mb-3'); ?>
                    <div class="tab-content">
<?php foreach ($staticTabs as $tab): $isActiveTab = ($tab['type'] === $currentStaticType); ?>
<div class="tab-pane fade<?php echo $isActiveTab ? ' show active' : ''; ?>" id="<?php echo $tab['pane']; ?>" role="tabpanel" aria-labelledby="tab-<?php echo $tab['pane']; ?>" data-loaded="<?php echo $isActiveTab ? 'true' : 'false'; ?>"><?php if ($isActiveTab): ?><fieldset class="static-qr-pane-fields"><?php include BASE_PATH . '/forms/static/' . $tab['partial']; ?></fieldset><?php else: ?><fieldset class="static-qr-pane-fields" disabled></fieldset><?php endif; ?></div>
<?php endforeach; ?>
                    </div>
                    <hr class="my-3">
                    <?php include BASE_PATH . '/forms/qrcode_options.php'; ?>
                    <div class="col-sm-12 mb-2">
                        <div class="row">
                            <div class="col-6 col-md-3">
                                <button type="submit" class="btn btn-primary">Submit</button>
                            </div>
                        </div>
                    </div>
                </form>
                <template id="country-code-options"><?php include BASE_PATH . '/forms/static/country-code.html'; ?></template>
              </div>
    </div><!-- /.card -->
</fieldset>

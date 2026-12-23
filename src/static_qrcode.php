<?php
require_once 'config/config.php';
session_start();
require_once BASE_PATH.'/includes/auth_validate.php';

$staticPartialMap = [
    'text'     => 'text.php',
    'email'    => 'email.php',
    'phone'    => 'phone.php',
    'sms'      => 'sms.php',
    'whatsapp' => 'whatsapp.php',
    'skype'    => 'skype.php',
    'location' => 'location.php',
    'vcard'    => 'vcard.php',
    'event'    => 'event.php',
    'bookmark' => 'bookmark.php',
    'wifi'     => 'wifi.php',
    'paypal'   => 'paypal.php',
    'bitcoin'  => 'bitcoin.php',
    '2fa'      => '2fa.php',
    'telegram' => 'telegram.php',
    'social'   => 'social.php',
    'crypto'   => 'crypto.php',
    'sepa'     => 'sepa.php',
    'pix'      => 'pix.php',
    'meeting'  => 'meeting.php',
    'mecard'   => 'mecard.php',
    'medical'  => 'medical.php',
];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && array_key_exists('partial', $_GET)) {
    $partialType = $_GET['partial'];
    if (!is_string($partialType) || !isset($staticPartialMap[$partialType])) {
        http_response_code(400);
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'Invalid static QR partial type.';
        exit();
    }

    header('Content-Type: text/html; charset=UTF-8');
    header('X-Static-Tab-Partial: 1');
    header_remove('Pragma');
    header_remove('Expires');
    header('Cache-Control: private, max-age=300');
    include BASE_PATH . '/forms/static/' . $staticPartialMap[$partialType];
    exit();
}

require_once BASE_PATH . '/lib/StaticQrcode/StaticQrcode.php';

$static_qrcode_instance = new StaticQrcode();

$edit = false;
if($_SERVER["REQUEST_METHOD"] === "GET" && isset($_GET["edit"]) && $_GET["edit"] == "true" && isset($_GET["id"])) {
    if (!is_scalar($_GET["id"]) || filter_var($_GET["id"], FILTER_VALIDATE_INT) === false || (int)$_GET["id"] <= 0) {
        withSessionWrite(function () {
            $_SESSION['failure'] = "Qrcode not found";
        });
        header('Location: static_qrcodes.php');
        exit();
    }
    $edit = true;
    $static_qrcode = $static_qrcode_instance->getQrcode((int)$_GET["id"]);
    if ($_SESSION['type'] !== 'super' && (empty($static_qrcode['id_owner']) || (int)$static_qrcode['id_owner'] !== (int)$_SESSION['user_id'])) {
        withSessionWrite(function () {
            $_SESSION['failure'] = "You cannot edit this qrcode because it belongs to another user";
        });
        header('Location: static_qrcodes.php');
        exit();
    }
}

if($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!validateCsrfToken()) {
        withSessionWrite(function () {
            $_SESSION['failure'] = "Invalid or missing CSRF token";
        });
        header('Location: static_qrcodes.php');
        exit();
    }

    // Release session lock before external QR HTTP fetch, file writes, and DB mutations
    releaseSessionLock();

    if(isset($_POST["del_id"])) {
        if (!is_scalar($_POST["del_id"])) {
            withSessionWrite(function () {
                $_SESSION['failure'] = "Qrcode not found";
            });
            header('Location: static_qrcodes.php');
            exit();
        }
        $static_qrcode_instance->deleteQrcode($_POST["del_id"]);
    } else if(isset($_POST["edit"])) {
        if (!isset($_POST["id"]) || !is_scalar($_POST["id"])) {
            withSessionWrite(function () {
                $_SESSION['failure'] = "Qrcode not found";
            });
            header('Location: static_qrcodes.php');
            exit();
        }
        $static_qrcode_instance->editQrcode($_POST);
    } else {
        // CSRF token is validated above for all static QR type submissions
        // The shared static QR form provides a hidden csrf_token field
        $type = $_GET['type'] ?? '';
        if (!is_string($type)) {
            withSessionWrite(function () {
                $_SESSION['failure'] = 'Invalid input provided.';
            });
            header('Location: static_qrcodes.php');
            exit();
        }
        $typeFields = [
            'text'     => ['text'],
            'email'    => ['email', 'subject', 'message'],
            'phone'    => ['country_code', 'phone_number'],
            'sms'      => ['country_code', 'phone_number', 'message'],
            'whatsapp' => ['country_code', 'phone_number', 'message'],
            'skype'    => ['skype_username'],
            'location' => ['latitude', 'longitude'],
            'vcard'    => ['full_name', 'nickname', 'email', 'website', 'phone', 'home_phone', 'work_phone', 'company', 'role', 'categories', 'note', 'photo', 'address', 'city', 'post_code', 'state'],
            'event'    => ['title', 'start', 'end', 'timezone', 'location', 'description', 'url'],
            'bookmark' => ['url', 'title'],
            'wifi'     => ['encryption', 'ssid', 'password'],
            'paypal'   => ['payment_type', 'email', 'item_name', 'item_id', 'amount', 'currency', 'shipping', 'tax_rate'],
            'bitcoin'  => ['address', 'amount', 'label', 'message'],
            '2fa'      => ['algorithms', 'secret', 'label', 'issuer'],
            'telegram' => ['username', 'message'],
            'social'   => ['platform', 'username', 'custom_url'],
            'crypto'   => ['currency', 'address', 'amount', 'message'],
            'sepa'     => ['name', 'iban', 'bic', 'amount', 'remittance'],
            'pix'      => ['pix_key', 'merchant_name', 'merchant_city', 'amount', 'txid'],
            'meeting'  => ['platform', 'meeting_id', 'password', 'url'],
            'mecard'   => ['name', 'reading', 'tel', 'email', 'memo', 'address', 'url'],
            'medical'  => ['name', 'blood_type', 'allergies', 'medications', 'emergency_contact', 'notes'],
        ];

        if (isset($typeFields[$type])) {
            foreach ($typeFields[$type] as $field) {
                if (isset($_POST[$field]) && !is_scalar($_POST[$field])) {
                    withSessionWrite(function () {
                        $_SESSION['failure'] = 'Invalid input provided.';
                    });
                    header('Location: static_qrcodes.php');
                    exit();
                }
            }
        }

        switch($type){
            case 'text':         $static_qrcode_instance->textQrcode($_POST['text'] ?? '');
                break;

            case 'email':        $static_qrcode_instance->emailQrcode($_POST['email'] ?? '', $_POST['subject'] ?? '', $_POST['message'] ?? '');
                break;

            case 'phone':        $static_qrcode_instance->phoneQrcode($_POST['country_code'] ?? '', $_POST['phone_number'] ?? '');
                break;

            case 'sms':          $static_qrcode_instance->smsQrcode($_POST['country_code'] ?? '', $_POST['phone_number'] ?? '', $_POST['message'] ?? '');
                break;

            case 'whatsapp':     $static_qrcode_instance->whatsappQrcode($_POST['country_code'] ?? '', $_POST['phone_number'] ?? '', $_POST['message'] ?? '');
                break;

            case 'skype':        $static_qrcode_instance->skypeQrcode($_POST['skype_username'] ?? '');
                break;

            case 'location':     $static_qrcode_instance->locationQrcode($_POST['latitude'] ?? '', $_POST['longitude'] ?? '');
                break;

            case 'vcard':        $static_qrcode_instance->vcardQrcode($_POST['full_name'] ?? '', $_POST['nickname'] ?? '', $_POST['email'] ?? '', $_POST['website'] ?? '', $_POST['phone'] ?? '', $_POST['home_phone'] ?? '', $_POST['work_phone'] ?? '', $_POST['company'] ?? '', $_POST['role'] ?? '', $_POST['categories'] ?? '', $_POST['note'] ?? '', $_POST['photo'] ?? '', $_POST['address'] ?? '', $_POST['city'] ?? '', $_POST['post_code'] ?? '', $_POST['state'] ?? '');
                break;

            case 'event':        $static_qrcode_instance->eventQrcode($_POST['title'] ?? '', $_POST['start'] ?? '', $_POST['end'] ?? '', $_POST['timezone'] ?? '', $_POST['location'] ?? '', $_POST['description'] ?? '', $_POST['url'] ?? '');
                break;

            case 'bookmark':     $static_qrcode_instance->bookmarkQrcode($_POST['url'] ?? '', $_POST['title'] ?? '');
                break;

            case 'wifi':         $static_qrcode_instance->wifiQrcode($_POST['encryption'] ?? '', $_POST['ssid'] ?? '', $_POST['password'] ?? '');
                break;

            case 'paypal':       $static_qrcode_instance->paypalQrcode($_POST['payment_type'] ?? '', $_POST['email'] ?? '', $_POST['item_name'] ?? '', $_POST['item_id'] ?? '', $_POST['amount'] ?? '', $_POST['currency'] ?? '', $_POST['shipping'] ?? '', $_POST['tax_rate'] ?? '');
                break;

            case 'bitcoin':      $static_qrcode_instance->bitcoinQrcode($_POST['address'] ?? '', $_POST['amount'] ?? '', $_POST['label'] ?? '', $_POST['message'] ?? '');
                break;

            case '2fa':          $static_qrcode_instance->twofaQrcode($_POST['algorithms'] ?? '', $_POST['secret'] ?? '', rawurlencode($_POST['label'] ?? ''), rawurlencode($_POST['issuer'] ?? ''));
                break;

            case 'telegram':     $static_qrcode_instance->telegramQrcode($_POST['username'] ?? '', $_POST['message'] ?? '');
                break;

            case 'social':       $static_qrcode_instance->socialQrcode($_POST['platform'] ?? '', $_POST['username'] ?? '', $_POST['custom_url'] ?? '');
                break;

            case 'crypto':       $static_qrcode_instance->cryptoQrcode($_POST['currency'] ?? '', $_POST['address'] ?? '', $_POST['amount'] ?? '', $_POST['message'] ?? '');
                break;

            case 'sepa':         $static_qrcode_instance->sepaQrcode($_POST['name'] ?? '', $_POST['iban'] ?? '', $_POST['bic'] ?? '', $_POST['amount'] ?? '', $_POST['remittance'] ?? '');
                break;

            case 'pix':          $static_qrcode_instance->pixQrcode($_POST['pix_key'] ?? '', $_POST['merchant_name'] ?? '', $_POST['merchant_city'] ?? '', $_POST['amount'] ?? '', $_POST['txid'] ?? '');
                break;

            case 'meeting':      $static_qrcode_instance->meetingQrcode($_POST['platform'] ?? '', $_POST['meeting_id'] ?? '', $_POST['password'] ?? '', $_POST['url'] ?? '');
                break;

            case 'mecard':       $static_qrcode_instance->mecardQrcode($_POST['name'] ?? '', $_POST['reading'] ?? '', $_POST['tel'] ?? '', $_POST['email'] ?? '', $_POST['memo'] ?? '', $_POST['address'] ?? '', $_POST['url'] ?? '');
                break;

            case 'medical':      $static_qrcode_instance->medicalQrcode($_POST['name'] ?? '', $_POST['blood_type'] ?? '', $_POST['allergies'] ?? '', $_POST['medications'] ?? '', $_POST['emergency_contact'] ?? '', $_POST['notes'] ?? '');
                break;
        }
    }
}

getCsrfToken();
$formRecovery = consumeFormRecovery($edit ? 'static_edit' : 'static_add');
setActiveFormRecovery($formRecovery);
$flashMessages = consumeFlashMessages();
releaseSessionLock();

$requestedStaticType = null;
if (is_array($formRecovery) && !empty($formRecovery['active_tab']) && is_string($formRecovery['active_tab'])) {
    $requestedStaticType = $formRecovery['active_tab'];
} elseif (isset($_GET['type']) && is_string($_GET['type'])) {
    $requestedStaticType = $_GET['type'];
}
$activeStaticType = ($requestedStaticType !== null && isset($staticPartialMap[$requestedStaticType]))
    ? $requestedStaticType
    : 'text';

// PERF-02: Pre-fetch users list once for all static QR sub-form tabs
if (isset($_SESSION['type']) && $_SESSION['type'] === 'super') {
    require_once BASE_PATH . '/lib/Users/Users.php';
    $allUsers = (new Users())->getAllUsers();
}
$pageTitle = $edit ? 'Edit Static QR Code' : 'Add Static QR Code';
$pageAssets = ['validation'];
?>
<!DOCTYPE html>
<html lang="en">
    <head>
    <?php include './includes/head.php'; ?>
    </head>
<body class="hold-transition sidebar-mini layout-fixed layout-navbar-fixed layout-footer-fixed">
<div class="wrapper">
  <!-- Navbar -->
  <?php include './includes/navbar.php'; ?>
  <!-- /.navbar -->

  <!-- Main Sidebar Container -->
  <?php include './includes/sidebar.php'; ?>
  <!-- /.Main Sidebar Container -->

  <!-- Content Wrapper. Contains page content -->
  <main id="main-content" class="content-wrapper" tabindex="-1">
    <!-- Content Header (Page header) -->
    <div class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
            
          <div class="col-sm-6">
            <h1 class="m-0 text-dark"><?php echo ($edit) ? "Edit" : "Add"; ?> Qr code</h1>
          </div><!-- /.col -->
        </div><!-- /.row -->
      </div><!-- /.container-fluid -->
    </div>
    <!-- /.content-header -->
    
    <!-- Flash messages -->
    <?php include BASE_PATH.'/includes/flash_messages.php'; ?>
    <!-- /.Flash messages -->

    <!-- Main content -->
    <section class="content">
        <div class="container-fluid">
            <div class="row">
                <div class="<?php echo $edit ? 'col-12' : 'col-xl-8 col-lg-7'; ?>">
                    <div class="card card-primary card-outline">
                        <div class="card-header">
                            <h2 class="card-title font-weight-bold"><i class="fas fa-qrcode mr-2" aria-hidden="true"></i><?php echo ($edit) ? "Edit Static QR Code" : "Static QR Code Generator"; ?></h2>
                        </div>
                        <?php if($edit) {?>
                            <form class="form" action="" method="post" id="static_form" enctype="multipart/form-data">
                                <div class="card-body">
                                    <?php include BASE_PATH . '/forms/form_static_edit.php';?>
                                </div>
                                <div class="card-footer">
                                    <button type="submit" class="btn btn-primary"><i class="fas fa-check mr-1"></i> Submit</button>
                                </div>
                            </form>
                        <?php } else { ?>
                            <div class="card-body p-2 p-md-3">
                                <?php include BASE_PATH . '/forms/form_static_add.php'; ?>
                            </div>
                        <?php } ?>
                    </div>
                </div>
                <?php if (!$edit): ?>
                <div class="col-xl-4 col-lg-5">
                    <?php include BASE_PATH . '/includes/qr_live_preview_card.php'; ?>
                </div>
                <?php endif; ?>
            </div>
        </div><!--/. container-fluid -->
    </section><!-- /.content -->
  </main><!-- /.content-wrapper -->

<!-- Footer and scripts -->
<?php include './includes/footer.php'; ?>
<script src="dist/js/qr-preview.js?v=<?php echo urlencode($appVersionInfo['tag'] ?? '2.3.0'); ?>"></script>

<!-- Page script -->
<script type="text/javascript" nonce="<?php echo cspNonce(); ?>">
$(document).ready(function(){
   if (typeof window.initAccessibleValidation === 'function') {
       window.initAccessibleValidation('#static_form', {
           summarySelector: '#static-form-error-summary',
           rules: {
               filename: {
                   required: true,
               }
           }
       });
   }
});
</script>

    <script nonce="<?php echo cspNonce(); ?>">
        $(function () {

            function populateCountryCodeSelects($container) {
                var template = document.getElementById('country-code-options');
                if (!template || !template.content) {
                    return;
                }
                $container.find('select[data-country-code-select]').each(function () {
                    var selectedValue = this.getAttribute('data-selected-value') || '';
                    if (this.options.length === 0 || (this.options.length === 1 && selectedValue !== '')) {
                        this.innerHTML = '';
                        this.appendChild(template.content.cloneNode(true));
                        if (selectedValue !== '') {
                            this.value = selectedValue;
                        }
                    }
                });
            }

            function initPaypalPrecision($container) {
                var currencySelect = $container.find('#paypal_currency')[0];
                var amountInput = $container.find('#paypal_amount')[0];
                var shippingInput = $container.find('#paypal_shipping')[0];
                if (!currencySelect || !amountInput || !shippingInput) {
                    return;
                }
                var zeroDecimalCurrencies = ['HUF', 'JPY'];
                function updatePaypalPrecision() {
                    var curr = currencySelect.value;
                    var step = zeroDecimalCurrencies.indexOf(curr) !== -1 ? '1' : '0.01';
                    amountInput.setAttribute('step', step);
                    shippingInput.setAttribute('step', step);
                }
                if (currencySelect.dataset.paypalPrecisionBound !== '1') {
                    currencySelect.addEventListener('change', updatePaypalPrecision);
                    currencySelect.dataset.paypalPrecisionBound = '1';
                }
                updatePaypalPrecision();
            }

            function initStaticPaneWidgets(qrType, $pane) {
                if (qrType === 'paypal') {
                    initPaypalPrecision($pane);
                }
            }

            function showPaneStatus($pane, html) {
                var $status = $pane.children('.static-qr-pane-status');
                if (!$status.length) {
                    $status = $('<div class="static-qr-pane-status"></div>').prependTo($pane);
                }
                $status.html(html);
            }

            function clearPaneStatus($pane) {
                $pane.children('.static-qr-pane-status').remove();
            }

            function loadStaticQrPane($tabLink, $activePane, qrType) {
                if (!qrType || $activePane.attr('data-loaded') === 'true' || $activePane.attr('data-loading') === 'true') {
                    return;
                }
                $activePane.attr('data-loading', 'true');
                showPaneStatus(
                    $activePane,
                    '<div class="text-muted py-2"><i class="fas fa-spinner fa-spin mr-1" aria-hidden="true"></i>Loading fields...</div>'
                );

                fetch('static_qrcode.php?partial=' + encodeURIComponent(qrType), {
                    credentials: 'same-origin',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                })
                    .then(function (response) {
                        if (
                            response.status !== 200 ||
                            response.redirected ||
                            response.headers.get('X-Static-Tab-Partial') !== '1'
                        ) {
                            throw new Error('Unexpected partial response');
                        }
                        return response.text();
                    })
                    .then(function (html) {
                        var $fieldset = $activePane.children('fieldset');
                        $fieldset.html(html);
                        clearPaneStatus($activePane);
                        $activePane.attr('data-loaded', 'true');
                        $activePane.removeAttr('data-loading');
                        populateCountryCodeSelects($activePane);
                        initStaticPaneWidgets(qrType, $activePane);

                        var $currentActiveLink = $('a[data-toggle="pill"][data-qr-type].active');
                        var isStillActive = $activePane.hasClass('active') &&
                            $currentActiveLink.length === 1 &&
                            $currentActiveLink.attr('href') === '#' + $activePane.attr('id');

                        if (isStillActive) {
                            $('.tab-content .tab-pane > fieldset').prop('disabled', true);
                            $fieldset.prop('disabled', false);
                            var $firstControl = $fieldset.find('input, textarea, select').first();
                            if ($firstControl.length) {
                                $firstControl.trigger('change');
                            }
                        } else {
                            $fieldset.prop('disabled', true);
                        }
                    })
                    .catch(function () {
                        $activePane.removeAttr('data-loading');
                        $activePane.attr('data-loaded', 'false');
                        $activePane.children('fieldset').prop('disabled', true);
                        showPaneStatus(
                            $activePane,
                            '<div class="alert alert-warning d-flex align-items-center justify-content-between mb-2" role="alert">' +
                                '<span>Unable to load tab fields. Your session may have expired or the network request failed.</span>' +
                                '<button type="button" class="btn btn-sm btn-outline-dark ml-2 static-qr-retry-btn">Retry</button>' +
                            '</div>'
                        );
                    });
            }

            function activateStaticQrTab($tabLink) {
                var qrType = $tabLink.attr('data-qr-type');
                var targetSelector = $tabLink.attr('href');
                if (qrType) {
                    $('#static_form').attr('action', 'static_qrcode.php?type=' + encodeURIComponent(qrType));
                }
                if (targetSelector && targetSelector.charAt(0) === '#') {
                    var $activePane = $(targetSelector);
                    if (typeof window.clearFormValidationState === 'function') {
                        window.clearFormValidationState('#static_form', '#static-form-error-summary');
                    }
                    $('.tab-content .tab-pane > fieldset').prop('disabled', true);
                    if ($activePane.attr('data-loaded') === 'true') {
                        $activePane.children('fieldset').prop('disabled', false);
                        populateCountryCodeSelects($activePane);
                        initStaticPaneWidgets(qrType, $activePane);
                    } else {
                        loadStaticQrPane($tabLink, $activePane, qrType);
                    }
                }
            }

            var $initialActivePane = $('.tab-content .tab-pane.active');
            if ($initialActivePane.length) {
                var $initialTabLink = $('a[data-toggle="pill"][data-qr-type].active');
                var initialQrType = $initialTabLink.attr('data-qr-type') || 'text';
                populateCountryCodeSelects($initialActivePane);
                initStaticPaneWidgets(initialQrType, $initialActivePane);
            }

            $('a[data-toggle="pill"][data-qr-type]').on('shown.bs.tab', function (event) {
                activateStaticQrTab($(event.target));
            });

            $(document).on('click', '.static-qr-retry-btn', function () {
                var $pane = $(this).closest('.tab-pane');
                var paneId = $pane.attr('id');
                if (!paneId) {
                    return;
                }
                var $tabLink = $('a[data-toggle="pill"][href="#' + paneId + '"]');
                var qrType = $tabLink.attr('data-qr-type');
                loadStaticQrPane($tabLink, $pane, qrType);
            });

            var staticFormEl = document.getElementById('static_form');
            if (staticFormEl) {
                staticFormEl.addEventListener('submit', function (event) {
                    var activePane = staticFormEl.querySelector('.tab-content .tab-pane.active');
                    if (activePane && activePane.getAttribute('data-loaded') === 'false') {
                        event.preventDefault();
                        event.stopImmediatePropagation();
                    }
                }, true);
            }

        })
    </script>
</body>
</html>
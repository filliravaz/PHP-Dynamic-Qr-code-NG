<?php
if (!function_exists('formScopedId')) {
    require_once BASE_PATH . '/helpers/helpers.php';
}
?>
<fieldset>
    <div class="card card-primary card-outline card-outline-tabs">
            <div class="card-header p-0 border-bottom-0">
                <ul class="nav nav-tabs flex-wrap" role="tablist" aria-label="Static QR code types">
                  <li class="nav-item" role="presentation">
                    <a class="nav-link active" id="tab-text" data-toggle="pill" href="#text" data-qr-type="text" role="tab" aria-controls="text" aria-selected="true" tabindex="0">Text <i class="fas fa-align-left" aria-hidden="true"></i></a>
                  </li>
                  <li class="nav-item" role="presentation">
                    <a class="nav-link" id="tab-email" data-toggle="pill" href="#email" data-qr-type="email" role="tab" aria-controls="email" aria-selected="false" tabindex="-1">Email <i class="far fa-envelope" aria-hidden="true"></i></a>
                  </li>
                  <li class="nav-item" role="presentation">
                    <a class="nav-link" id="tab-phone" data-toggle="pill" href="#phone" data-qr-type="phone" role="tab" aria-controls="phone" aria-selected="false" tabindex="-1">Phone <i class="fas fa-phone-volume" aria-hidden="true"></i></a>
                  </li>
                  <li class="nav-item" role="presentation">
                    <a class="nav-link" id="tab-sms" data-toggle="pill" href="#sms" data-qr-type="sms" role="tab" aria-controls="sms" aria-selected="false" tabindex="-1">Sms <i class="far fa-comments" aria-hidden="true"></i></a>
                  </li>
                  <li class="nav-item" role="presentation">
                    <a class="nav-link" id="tab-whatsapp" data-toggle="pill" href="#whatsapp" data-qr-type="whatsapp" role="tab" aria-controls="whatsapp" aria-selected="false" tabindex="-1">Whatsapp <i class="fab fa-whatsapp" aria-hidden="true"></i></a>
                  </li>
                  <li class="nav-item" role="presentation">
                    <a class="nav-link" id="tab-skype" data-toggle="pill" href="#skype" data-qr-type="skype" role="tab" aria-controls="skype" aria-selected="false" tabindex="-1">Skype <i class="fab fa-skype" aria-hidden="true"></i></a>
                  </li>
                  <li class="nav-item" role="presentation">
                    <a class="nav-link" id="tab-location" data-toggle="pill" href="#location" data-qr-type="location" role="tab" aria-controls="location" aria-selected="false" tabindex="-1">Location <i class="fas fa-map-marker-alt" aria-hidden="true"></i></a>
                  </li>
                  <li class="nav-item" role="presentation">
                    <a class="nav-link" id="tab-vcard" data-toggle="pill" href="#vcard" data-qr-type="vcard" role="tab" aria-controls="vcard" aria-selected="false" tabindex="-1">Vcard 4.0 <i class="far fa-address-card" aria-hidden="true"></i></a>
                  </li>
                  <li class="nav-item" role="presentation">
                    <a class="nav-link" id="tab-mecard" data-toggle="pill" href="#mecard" data-qr-type="mecard" role="tab" aria-controls="mecard" aria-selected="false" tabindex="-1">MeCard <i class="fas fa-id-badge" aria-hidden="true"></i></a>
                  </li>
                  <li class="nav-item" role="presentation">
                    <a class="nav-link" id="tab-event" data-toggle="pill" href="#event" data-qr-type="event" role="tab" aria-controls="event" aria-selected="false" tabindex="-1">Event <i class="fas fa-calendar-alt" aria-hidden="true"></i></a>
                  </li>
                  <li class="nav-item" role="presentation">
                    <a class="nav-link" id="tab-bookmark" data-toggle="pill" href="#bookmark" data-qr-type="bookmark" role="tab" aria-controls="bookmark" aria-selected="false" tabindex="-1">Bookmark <i class="far fa-bookmark" aria-hidden="true"></i></a>
                  </li>
                  <li class="nav-item" role="presentation">
                    <a class="nav-link" id="tab-wifi" data-toggle="pill" href="#wifi" data-qr-type="wifi" role="tab" aria-controls="wifi" aria-selected="false" tabindex="-1">Wifi <i class="fas fa-wifi" aria-hidden="true"></i></a>
                  </li>
                  <li class="nav-item" role="presentation">
                    <a class="nav-link" id="tab-paypal" data-toggle="pill" href="#paypal" data-qr-type="paypal" role="tab" aria-controls="paypal" aria-selected="false" tabindex="-1">Paypal <i class="fab fa-paypal" aria-hidden="true"></i></a>
                  </li>
                  <li class="nav-item" role="presentation">
                    <a class="nav-link" id="tab-bitcoin" data-toggle="pill" href="#bitcoin" data-qr-type="bitcoin" role="tab" aria-controls="bitcoin" aria-selected="false" tabindex="-1">Bitcoin <i class="fab fa-bitcoin" aria-hidden="true"></i></a>
                  </li>
                  <li class="nav-item" role="presentation">
                    <a class="nav-link" id="tab-crypto" data-toggle="pill" href="#crypto" data-qr-type="crypto" role="tab" aria-controls="crypto" aria-selected="false" tabindex="-1">Crypto <i class="fab fa-ethereum" aria-hidden="true"></i></a>
                  </li>
                  <li class="nav-item" role="presentation">
                    <a class="nav-link" id="tab-sepa" data-toggle="pill" href="#sepa" data-qr-type="sepa" role="tab" aria-controls="sepa" aria-selected="false" tabindex="-1">SEPA <i class="fas fa-university" aria-hidden="true"></i></a>
                  </li>
                  <li class="nav-item" role="presentation">
                    <a class="nav-link" id="tab-pix" data-toggle="pill" href="#pix" data-qr-type="pix" role="tab" aria-controls="pix" aria-selected="false" tabindex="-1">Pix <i class="fas fa-money-bill-wave" aria-hidden="true"></i></a>
                  </li>
                  <li class="nav-item" role="presentation">
                    <a class="nav-link" id="tab-telegram" data-toggle="pill" href="#telegram" data-qr-type="telegram" role="tab" aria-controls="telegram" aria-selected="false" tabindex="-1">Telegram <i class="fab fa-telegram" aria-hidden="true"></i></a>
                  </li>
                  <li class="nav-item" role="presentation">
                    <a class="nav-link" id="tab-social" data-toggle="pill" href="#social" data-qr-type="social" role="tab" aria-controls="social" aria-selected="false" tabindex="-1">Social <i class="fas fa-share-alt" aria-hidden="true"></i></a>
                  </li>
                  <li class="nav-item" role="presentation">
                    <a class="nav-link" id="tab-meeting" data-toggle="pill" href="#meeting" data-qr-type="meeting" role="tab" aria-controls="meeting" aria-selected="false" tabindex="-1">Meeting <i class="fas fa-video" aria-hidden="true"></i></a>
                  </li>
                  <li class="nav-item" role="presentation">
                    <a class="nav-link" id="tab-medical" data-toggle="pill" href="#medical" data-qr-type="medical" role="tab" aria-controls="medical" aria-selected="false" tabindex="-1">Medical ID <i class="fas fa-first-aid" aria-hidden="true"></i></a>
                  </li>
                  <li class="nav-item" role="presentation">
                    <a class="nav-link" id="tab-twofa" data-toggle="pill" href="#twofa" data-qr-type="2fa" role="tab" aria-controls="twofa" aria-selected="false" tabindex="-1">2FA <i class="fa fa-key" aria-hidden="true"></i></a>
                  </li>
                </ul>
            </div>
              <div class="card-body">
                <form class="form" action="static_qrcode.php?type=text" method="post" id="static_form" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>"/>
                    <div class="tab-content">
                        <div class="tab-pane fade show active" id="text" role="tabpanel" aria-labelledby="tab-text">
                            <fieldset class="static-qr-pane-fields">
                                <?php include BASE_PATH . '/forms/static/text.php'; ?>
                            </fieldset>
                        </div>
                        <div class="tab-pane fade" id="email" role="tabpanel" aria-labelledby="tab-email">
                            <fieldset class="static-qr-pane-fields" disabled>
                                <?php include BASE_PATH . '/forms/static/email.php'; ?>
                            </fieldset>
                        </div>
                        <div class="tab-pane fade" id="phone" role="tabpanel" aria-labelledby="tab-phone">
                            <fieldset class="static-qr-pane-fields" disabled>
                                <?php include BASE_PATH . '/forms/static/phone.php'; ?>
                            </fieldset>
                        </div>
                        <div class="tab-pane fade" id="sms" role="tabpanel" aria-labelledby="tab-sms">
                            <fieldset class="static-qr-pane-fields" disabled>
                                <?php include BASE_PATH . '/forms/static/sms.php'; ?>
                            </fieldset>
                        </div>
                        <div class="tab-pane fade" id="whatsapp" role="tabpanel" aria-labelledby="tab-whatsapp">
                            <fieldset class="static-qr-pane-fields" disabled>
                                <?php include BASE_PATH . '/forms/static/whatsapp.php'; ?>
                            </fieldset>
                        </div>
                        <div class="tab-pane fade" id="skype" role="tabpanel" aria-labelledby="tab-skype">
                            <fieldset class="static-qr-pane-fields" disabled>
                                <?php include BASE_PATH . '/forms/static/skype.php'; ?>
                            </fieldset>
                        </div>
                        <div class="tab-pane fade" id="location" role="tabpanel" aria-labelledby="tab-location">
                            <fieldset class="static-qr-pane-fields" disabled>
                                <?php include BASE_PATH . '/forms/static/location.php'; ?>
                            </fieldset>
                        </div>
                        <div class="tab-pane fade" id="vcard" role="tabpanel" aria-labelledby="tab-vcard">
                            <fieldset class="static-qr-pane-fields" disabled>
                                <?php include BASE_PATH . '/forms/static/vcard.php'; ?>
                            </fieldset>
                        </div>
                        <div class="tab-pane fade" id="mecard" role="tabpanel" aria-labelledby="tab-mecard">
                            <fieldset class="static-qr-pane-fields" disabled>
                                <?php include BASE_PATH . '/forms/static/mecard.php'; ?>
                            </fieldset>
                        </div>
                        <div class="tab-pane fade" id="event" role="tabpanel" aria-labelledby="tab-event">
                            <fieldset class="static-qr-pane-fields" disabled>
                                <?php include BASE_PATH . '/forms/static/event.php'; ?>
                            </fieldset>
                        </div>
                        <div class="tab-pane fade" id="bookmark" role="tabpanel" aria-labelledby="tab-bookmark">
                            <fieldset class="static-qr-pane-fields" disabled>
                                <?php include BASE_PATH . '/forms/static/bookmark.php'; ?>
                            </fieldset>
                        </div>
                        <div class="tab-pane fade" id="wifi" role="tabpanel" aria-labelledby="tab-wifi">
                            <fieldset class="static-qr-pane-fields" disabled>
                                <?php include BASE_PATH . '/forms/static/wifi.php'; ?>
                            </fieldset>
                        </div>
                        <div class="tab-pane fade" id="paypal" role="tabpanel" aria-labelledby="tab-paypal">
                            <fieldset class="static-qr-pane-fields" disabled>
                                <?php include BASE_PATH . '/forms/static/paypal.php'; ?>
                            </fieldset>
                        </div>
                        <div class="tab-pane fade" id="bitcoin" role="tabpanel" aria-labelledby="tab-bitcoin">
                            <fieldset class="static-qr-pane-fields" disabled>
                                <?php include BASE_PATH . '/forms/static/bitcoin.php'; ?>
                            </fieldset>
                        </div>
                        <div class="tab-pane fade" id="crypto" role="tabpanel" aria-labelledby="tab-crypto">
                            <fieldset class="static-qr-pane-fields" disabled>
                                <?php include BASE_PATH . '/forms/static/crypto.php'; ?>
                            </fieldset>
                        </div>
                        <div class="tab-pane fade" id="sepa" role="tabpanel" aria-labelledby="tab-sepa">
                            <fieldset class="static-qr-pane-fields" disabled>
                                <?php include BASE_PATH . '/forms/static/sepa.php'; ?>
                            </fieldset>
                        </div>
                        <div class="tab-pane fade" id="pix" role="tabpanel" aria-labelledby="tab-pix">
                            <fieldset class="static-qr-pane-fields" disabled>
                                <?php include BASE_PATH . '/forms/static/pix.php'; ?>
                            </fieldset>
                        </div>
                        <div class="tab-pane fade" id="telegram" role="tabpanel" aria-labelledby="tab-telegram">
                            <fieldset class="static-qr-pane-fields" disabled>
                                <?php include BASE_PATH . '/forms/static/telegram.php'; ?>
                            </fieldset>
                        </div>
                        <div class="tab-pane fade" id="social" role="tabpanel" aria-labelledby="tab-social">
                            <fieldset class="static-qr-pane-fields" disabled>
                                <?php include BASE_PATH . '/forms/static/social.php'; ?>
                            </fieldset>
                        </div>
                        <div class="tab-pane fade" id="meeting" role="tabpanel" aria-labelledby="tab-meeting">
                            <fieldset class="static-qr-pane-fields" disabled>
                                <?php include BASE_PATH . '/forms/static/meeting.php'; ?>
                            </fieldset>
                        </div>
                        <div class="tab-pane fade" id="medical" role="tabpanel" aria-labelledby="tab-medical">
                            <fieldset class="static-qr-pane-fields" disabled>
                                <?php include BASE_PATH . '/forms/static/medical.php'; ?>
                            </fieldset>
                        </div>
                        <div class="tab-pane fade" id="twofa" role="tabpanel" aria-labelledby="tab-twofa">
                            <fieldset class="static-qr-pane-fields" disabled>
                                <?php include BASE_PATH . '/forms/static/2fa.php'; ?>
                            </fieldset>
                        </div>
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

<?php
if (!function_exists('renderRequiredFieldsLegend')) {
    require_once BASE_PATH . '/helpers/helpers.php';
}
?>
<fieldset>
    <div class="col-sm-12">
        <?php echo renderRequiredFieldsLegend(); ?>
        <?php echo renderLiveAlertContainer('dynamic-form-error-summary', 'alert', 'form-validation-summary mb-3'); ?>
    </div>
    <div class="col-sm-12 mb-3">
        <div class="row">
            <div class="col-12 col-md-8">
                <div class="form-group">
                    <?php echo renderFormLabel('link', 'Destination Target URL', '', false, true); ?>
                    <div class="input-group">
                        <div class="input-group-prepend">
                            <span class="input-group-text"><i class="fas fa-link" aria-hidden="true"></i></span>
                        </div>
                        <input type="url" pattern="https?://.*" name="link" value="" placeholder="https://example.com" class="form-control" required="required" aria-required="true" id="link">
                    </div>
                    <small class="form-text text-muted">The dynamic QR code will redirect visitors to this URL (can be changed anytime later without re-printing).</small>
                </div>
            </div>
            <div class="col-12 col-md-4">
                <div class="form-group">
                    <label for="identifier">Redirect Identifier</label>
                    <input type="text" id="identifier" class="form-control" placeholder="Auto-generated unique slug" disabled>
                    <small class="form-text text-muted">A random redirect slug is assigned automatically upon creation. <em>Disclaimer: This preview may differ from the final QR code (the final code encodes an auto-generated slug for the integrated shortener).</em></small>
                </div>
            </div>
        </div>
    </div>

    <?php
    $qrOptionsShowFooter = false;
    $qrOptionsRequireColors = true;
    include BASE_PATH . '/forms/qrcode_options.php';
    ?>

    <!-- Filename, Format & Owner -->
    <div class="col-sm-12 mb-2">
        <div class="row">
            <div class="col-sm-6">
                <div class="form-group">
                    <?php echo renderFormLabel('filename', 'Filename', '', false, true); ?>
                    <input type="text" name="filename" value="" placeholder="My Dynamic QR Code" class="form-control input-filename" required="required" aria-required="true" id="filename">
                </div>
            </div>

            <div class="col-sm-3 col-6">
                <div class="form-group">
                    <?php echo renderFormLabel('format', 'Format', '', false, true); ?>
                    <select name="format" id="format" class="form-control select-format" required="required" aria-required="true">
                        <option value="png" selected>PNG</option>
                        <option value="svg">SVG</option>
                        <option value="webp">WebP</option>
                        <option value="jpeg">JPEG</option>
                    </select>
                </div>
            </div>

            <?php
            echo renderOwnerSelect([
                'id' => 'id_owner',
                'empty_label' => 'All',
                'col_class' => 'col-sm-3 col-6',
                'preserve_unavailable' => false,
            ]);
            ?>
        </div>
    </div>

    <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>"/>
</fieldset>

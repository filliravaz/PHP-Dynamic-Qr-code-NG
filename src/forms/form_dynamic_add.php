<?php
if (!function_exists('renderRequiredFieldsLegend')) {
    require_once BASE_PATH . '/helpers/helpers.php';
}
$dynAddErrors = getActiveFieldErrors();
$linkVal = oldInputValue('link', '');
$linkError = $dynAddErrors['link'] ?? '';
$filenameVal = oldInputValue('filename', '');
$filenameError = $dynAddErrors['filename'] ?? '';
$formatVal = oldInputValue('format', 'png');
$formatError = $dynAddErrors['format'] ?? '';
$ownerVal = oldInputValue('id_owner', '');
?>
<fieldset>
    <div class="col-sm-12">
        <?php echo renderRequiredFieldsLegend(); ?>
        <?php echo renderActiveFormRecoveryAlert('generating your QR code'); ?>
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
                        <input type="url" pattern="https?://.*" name="link" value="<?php echo htmlspecialchars($linkVal, ENT_QUOTES, 'UTF-8'); ?>" placeholder="https://example.com" class="form-control<?php echo $linkError !== '' ? ' is-invalid' : ''; ?>" required="required" aria-required="true" id="link"<?php echo renderFieldValidationAttrs('link', getActiveFieldErrors(), 'link'); ?>>
                    </div>
                    <?php echo renderFieldErrorFeedback('link', getActiveFieldErrors(), 'link'); ?>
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
                    <input type="text" name="filename" value="<?php echo htmlspecialchars($filenameVal, ENT_QUOTES, 'UTF-8'); ?>" placeholder="My Dynamic QR Code" class="form-control input-filename<?php echo $filenameError !== '' ? ' is-invalid' : ''; ?>" required="required" aria-required="true" id="filename"<?php echo renderFieldValidationAttrs('filename', getActiveFieldErrors(), 'filename'); ?>>
                    <?php echo renderFieldErrorFeedback('filename', getActiveFieldErrors(), 'filename'); ?>
                </div>
            </div>

            <div class="col-sm-3 col-6">
                <div class="form-group">
                    <?php echo renderFormLabel('format', 'Format', '', false, true); ?>
                    <select name="format" id="format" class="form-control select-format<?php echo $formatError !== '' ? ' is-invalid' : ''; ?>" required="required" aria-required="true"<?php echo renderFieldValidationAttrs('format', getActiveFieldErrors(), 'format'); ?>>
                        <option value="png"<?php echo $formatVal === 'png' ? ' selected' : ''; ?>>PNG</option>
                        <option value="svg"<?php echo $formatVal === 'svg' ? ' selected' : ''; ?>>SVG</option>
                        <option value="webp"<?php echo $formatVal === 'webp' ? ' selected' : ''; ?>>WebP</option>
                        <option value="jpeg"<?php echo $formatVal === 'jpeg' ? ' selected' : ''; ?>>JPEG</option>
                    </select>
                    <?php echo renderFieldErrorFeedback('format', getActiveFieldErrors(), 'format'); ?>
                </div>
            </div>

            <?php
            echo renderOwnerSelect([
                'id' => 'id_owner',
                'selected' => $ownerVal !== '' ? (int)$ownerVal : null,
                'empty_label' => 'All',
                'col_class' => 'col-sm-3 col-6',
                'preserve_unavailable' => false,
            ]);
            ?>
        </div>
    </div>

    <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>"/>
</fieldset>

<?php
if (!function_exists('renderRequiredFieldsLegend')) {
    require_once BASE_PATH . '/helpers/helpers.php';
}
$editFieldErrors = getActiveFieldErrors();
$filenameError = $editFieldErrors['filename'] ?? '';
$filenameValue = oldInputValue('filename', $edit ? (string)$static_qrcode['filename'] : '');
$ownerDefault = !empty($static_qrcode['id_owner']) ? (string)(int)$static_qrcode['id_owner'] : '';
$ownerSelected = oldInputValue('id_owner', $ownerDefault);
?>
<fieldset>
    <div class="col-sm-12">
        <?php echo renderRequiredFieldsLegend(); ?>
        <?php echo renderActiveFormRecoveryAlert('saving your changes'); ?>
        <?php echo renderLiveAlertContainer('static-form-error-summary', 'alert', 'form-validation-summary mb-3'); ?>
    </div>

    <div class="col-sm-4">
        <div class="form-group">
            <?php echo renderFormLabel('filename', 'Filename', '', false, true); ?>
            <p>N.B. You can change the name of the file visible in the table, however a new qr code will NOT be generated</p>
            <input type="text" name="filename" value="<?php echo htmlspecialchars($filenameValue, ENT_QUOTES, 'UTF-8'); ?>" placeholder="Filename" class="form-control<?php echo $filenameError !== '' ? ' is-invalid' : ''; ?>" required="required" aria-required="true" id="filename"<?php echo renderFieldValidationAttrs('filename', getActiveFieldErrors(), 'filename'); ?>>
            <?php echo renderFieldErrorFeedback('filename', getActiveFieldErrors(), 'filename'); ?>
        </div> 
    </div>

    <?php
    echo renderOwnerSelect([
        'id' => 'id_owner',
        'selected' => $ownerSelected !== '' ? (int)$ownerSelected : null,
        'empty_label' => 'Unassigned (superuser only)',
        'col_class' => 'col-sm-4',
        'preserve_unavailable' => true,
    ]);
    ?>

    <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>"/>
    <input type="hidden" name="id" value="<?php echo (int)$static_qrcode['id'];?>"/>
    <input type="hidden" name="edit" value="true"/>
    <input type="hidden" name="old_filename" value="<?php echo htmlspecialchars($static_qrcode['filename'], ENT_QUOTES, 'UTF-8');?>"/>
</fieldset>

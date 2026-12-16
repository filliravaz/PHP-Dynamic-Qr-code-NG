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
    <div class="col-sm-4">
        <div class="form-group">
            <label for="identifier">Redirect identifier</label>
            <input type="text" name="identifier" value="<?php echo htmlspecialchars($edit ? $dynamic_qrcode['identifier'] : '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="Identifier" class="form-control" id="identifier" readonly>
        </div>
    </div>
    

    <div class="col-sm-4">
        <div class="form-group">
            <?php echo renderFormLabel('filename', 'Filename', '', false, true); ?>
            <p>N.B. You can change the name of the file visible in the table, however a new qr code will NOT be generated</p>
            <input type="text" name="filename" value="<?php echo htmlspecialchars($edit ? $dynamic_qrcode['filename'] : '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="Filename" class="form-control" required="required" aria-required="true" id="filename">
        </div> 
    </div>
    
    <div class="col-sm-4">
        <div class="form-group">
            <?php echo renderFormLabel('link', 'URL', '', false, true); ?>
            <input type="url" pattern="https?://.*" name="link" value="<?php echo htmlspecialchars($edit ? $dynamic_qrcode['link'] : '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="Link" class="form-control" required="required" aria-required="true" id="link">
        </div>
    </div>
    

    <div class="col-sm-4">
        <?php
        echo renderRadioGroup(
            'Redirect to url',
            'state',
            [
                ['value' => 'enable', 'label' => 'Enable', 'id' => 'enable'],
                ['value' => 'disable', 'label' => 'Disable', 'id' => 'disable'],
            ],
            $edit ? ($dynamic_qrcode['state'] ?? null) : null,
            ['inline' => true, 'required' => true]
        );
        ?>
    </div>

    <?php
    echo renderOwnerSelect([
        'id' => 'id_owner',
        'selected' => !empty($dynamic_qrcode['id_owner']) ? (int)$dynamic_qrcode['id_owner'] : null,
        'empty_label' => 'Unassigned (superuser only)',
        'col_class' => 'col-sm-4',
        'preserve_unavailable' => true,
    ]);
    ?>

    <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>"/>
    <input type="hidden" name="id" value="<?php echo (int)$dynamic_qrcode['id'];?>"/>
    <input type="hidden" name="edit" value="true"/>
    <input type="hidden" name="old_filename" value="<?php echo htmlspecialchars($dynamic_qrcode['filename'], ENT_QUOTES, 'UTF-8');?>"/>
</fieldset>

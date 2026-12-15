<fieldset>

    <div class="col-sm-4">
        <div class="form-group">
            <label for="filename">Filename *</label>
            <p>N.B. You can change the name of the file visible in the table, however a new qr code will NOT be generated</p>
            <input type="text" name="filename" value="<?php echo htmlspecialchars($edit ? $static_qrcode['filename'] : '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="Filename" class="form-control" required="required" id = "filename">
        </div> 
    </div>

    <?php
    echo renderOwnerSelect([
        'id' => 'id_owner',
        'selected' => !empty($static_qrcode['id_owner']) ? (int)$static_qrcode['id_owner'] : null,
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

<!-- Input forms -->
    <div class="col-sm-4">
        <div class="form-group">
            <?php $fieldId = formScopedId('skype', 'username'); ?>
            <?php echo renderFormLabel($fieldId, 'Skype username', '', false, true); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="skype_username" value="" placeholder="" class="form-control" required aria-required="true">
        </div>
    </div>

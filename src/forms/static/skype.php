<!-- Input forms -->
    <div class="col-sm-4">
        <div class="form-group">
            <?php $fieldId = formScopedId('skype', 'username'); ?>
            <?php echo renderFormLabel($fieldId, 'Skype username *'); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="skype_username" value="" placeholder="" class="form-control">
        </div>
    </div>

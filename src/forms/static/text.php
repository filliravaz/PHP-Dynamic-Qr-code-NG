<!-- Input forms -->
    <div class="col-sm-6">
        <div class="form-group">
            <?php $fieldId = formScopedId('text', 'text'); ?>
            <?php echo renderFormLabel($fieldId, 'Text', '', false, true); ?>
            <textarea id="<?php echo $fieldId; ?>" class="form-control" name="text" rows="5" placeholder="" required aria-required="true"></textarea>
        </div>
    </div>

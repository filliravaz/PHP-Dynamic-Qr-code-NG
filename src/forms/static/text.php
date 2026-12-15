<!-- Input forms -->
    <div class="col-sm-6">
        <div class="form-group">
            <?php $fieldId = formScopedId('text', 'text'); ?>
            <?php echo renderFormLabel($fieldId, 'Text *'); ?>
            <textarea id="<?php echo $fieldId; ?>" class="form-control" name="text" rows="5" placeholder=""></textarea>
        </div>
    </div>

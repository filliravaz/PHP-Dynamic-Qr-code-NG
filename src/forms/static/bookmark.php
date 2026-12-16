<!-- Input forms -->
<div class="col-sm-12 mb-2">
    <div class="row">
        <div class="col-6 col-md-3">
            <div class="form-group">
                <?php $fieldId = formScopedId('bookmark', 'url'); ?>
                <?php echo renderFormLabel($fieldId, 'URL', '', false, true); ?>
                <input type="text" id="<?php echo $fieldId; ?>" name="url" value="" placeholder="" class="form-control" required aria-required="true">
            </div>
        </div>

        <div class="col-6 col-md-3">
            <div class="form-group">
                <?php $fieldId = formScopedId('bookmark', 'title'); ?>
                <?php echo renderFormLabel($fieldId, 'Title'); ?>
                <input type="text" id="<?php echo $fieldId; ?>" name="title" value="" placeholder="" class="form-control">
            </div>
        </div>
    </div>
</div>

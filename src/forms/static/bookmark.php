<!-- Input forms -->
<div class="col-sm-12 mb-2">
    <div class="row">
        <div class="col-6 col-md-3">
            <div class="form-group">
                <?php $fieldId = formScopedId('bookmark', 'url'); ?>
                <?php echo renderFormLabel($fieldId, 'URL', '', false, true); ?>
                <input type="text" id="<?php echo $fieldId; ?>" name="url" value="<?php echo htmlspecialchars(oldInputValue('url'), ENT_QUOTES, 'UTF-8'); ?>" placeholder="" class="form-control<?php echo hasActiveFieldError('url') ? ' is-invalid' : ''; ?>" required aria-required="true"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'url'); ?>>
                <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'url'); ?>
            </div>
        </div>

        <div class="col-6 col-md-3">
            <div class="form-group">
                <?php $fieldId = formScopedId('bookmark', 'title'); ?>
                <?php echo renderFormLabel($fieldId, 'Title'); ?>
                <input type="text" id="<?php echo $fieldId; ?>" name="title" value="<?php echo htmlspecialchars(oldInputValue('title'), ENT_QUOTES, 'UTF-8'); ?>" placeholder="" class="form-control<?php echo hasActiveFieldError('title') ? ' is-invalid' : ''; ?>"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'title'); ?>>
                <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'title'); ?>
            </div>
        </div>
    </div>
</div>

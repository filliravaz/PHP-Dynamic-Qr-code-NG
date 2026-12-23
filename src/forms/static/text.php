<!-- Input forms -->
    <div class="col-sm-6">
        <div class="form-group">
            <?php $fieldId = formScopedId('text', 'text'); ?>
            <?php echo renderFormLabel($fieldId, 'Text', '', false, true); ?>
            <textarea id="<?php echo $fieldId; ?>" class="form-control<?php echo hasActiveFieldError('text') ? ' is-invalid' : ''; ?>" name="text" rows="5" placeholder="" required aria-required="true"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'text'); ?>><?php echo htmlspecialchars(oldInputValue('text'), ENT_QUOTES, 'UTF-8'); ?></textarea>
            <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'text'); ?>
        </div>
    </div>

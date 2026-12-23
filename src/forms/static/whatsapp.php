<!-- Input forms -->
<div class="col-sm-12 mb-2">
    <div class="row">
    <?php echo renderPhoneFieldPair('whatsapp'); ?>
    </div>
</div>

<div class="col-sm-6">
        <div class="form-group">
            <?php $fieldId = formScopedId('whatsapp', 'message'); ?>
            <?php echo renderFormLabel($fieldId, 'Message', '', false, true); ?>
            <textarea id="<?php echo $fieldId; ?>" class="form-control<?php echo hasActiveFieldError('message') ? ' is-invalid' : ''; ?>" name="message" rows="5" placeholder="" required aria-required="true"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'message'); ?>><?php echo htmlspecialchars(oldInputValue('message'), ENT_QUOTES, 'UTF-8'); ?></textarea>
            <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'message'); ?>
        </div>
    </div>

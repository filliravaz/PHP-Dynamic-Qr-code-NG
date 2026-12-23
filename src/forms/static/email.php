<!-- Input forms -->
<div class="col-sm-12 mb-2">
    <div class="row">

    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php echo renderFormInput('email', 'email', 'Send to', [
                'type' => 'email',
                'value' => '',
                'placeholder' => 'E-mail',
                'autocomplete' => 'email',
                'required' => true,
            ]); ?>
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('email', 'subject'); ?>
            <?php echo renderFormLabel($fieldId, 'Subject'); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="subject" value="<?php echo htmlspecialchars(oldInputValue('subject'), ENT_QUOTES, 'UTF-8'); ?>" placeholder="" class="form-control<?php echo hasActiveFieldError('subject') ? ' is-invalid' : ''; ?>"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'subject'); ?>>
            <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'subject'); ?>
        </div>
    </div>
    </div>
</div>

<div class="col-sm-6">
        <div class="form-group">
            <?php $fieldId = formScopedId('email', 'message'); ?>
            <?php echo renderFormLabel($fieldId, 'Message', '', false, true); ?>
            <textarea id="<?php echo $fieldId; ?>" class="form-control<?php echo hasActiveFieldError('message') ? ' is-invalid' : ''; ?>" name="message" rows="5" placeholder="" required aria-required="true"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'message'); ?>><?php echo htmlspecialchars(oldInputValue('message'), ENT_QUOTES, 'UTF-8'); ?></textarea>
            <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'message'); ?>
        </div>
    </div>

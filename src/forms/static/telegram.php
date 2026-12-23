    <!-- Input forms -->
    <div class="col-sm-12 mb-2">
        <div class="row">
            <div class="col-12 col-md-4">
                <div class="form-group">
                    <?php echo renderFormInput('telegram', 'username', 'Telegram Username or Channel *', [
                        'type' => 'text',
                        'placeholder' => 'username',
                        'required' => true,
                        'pattern' => '^@?[A-Za-z0-9_]+$',
                        'title' => 'Letters, numbers, and underscores only',
                        'prepend' => '@',
                        'autocomplete' => 'section-telegram username',
                    ]); ?>
                </div>
            </div>
            <div class="col-12 col-md-6">
                <div class="form-group">
                    <?php $fieldId = formScopedId('telegram', 'message'); ?>
                    <?php echo renderFormLabel($fieldId, 'Pre-filled Message (Optional)'); ?>
                    <textarea id="<?php echo $fieldId; ?>" class="form-control<?php echo hasActiveFieldError('message') ? ' is-invalid' : ''; ?>" name="message" rows="2" placeholder="Hi! I got your contact from your QR code."<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'message'); ?>><?php echo htmlspecialchars(oldInputValue('message'), ENT_QUOTES, 'UTF-8'); ?></textarea>
                    <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'message'); ?>
                </div>
            </div>
        </div>
    </div>

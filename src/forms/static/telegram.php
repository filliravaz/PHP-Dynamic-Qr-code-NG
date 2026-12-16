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
                    <textarea id="<?php echo $fieldId; ?>" class="form-control" name="message" rows="2" placeholder="Hi! I got your contact from your QR code."></textarea>
                </div>
            </div>
        </div>
    </div>

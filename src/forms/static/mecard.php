    <!-- Input forms -->
    <div class="col-sm-12 mb-2">
        <div class="alert alert-info py-2 px-3 small">
            <i class="fas fa-id-card mr-1"></i> <strong>MeCard</strong> is a compact mobile address book standard, widely supported across iOS and Android camera scanners.
        </div>
        <div class="row">
            <div class="col-12 col-md-4">
                <div class="form-group">
                    <?php echo renderFormInput('mecard', 'name', 'Full Name *', [
                        'type' => 'text',
                        'placeholder' => 'Doe, John',
                        'required' => true,
                        'autocomplete' => 'name',
                    ]); ?>
                </div>
            </div>
            <div class="col-12 col-md-4">
                <div class="form-group">
                    <?php $fieldId = formScopedId('mecard', 'reading'); ?>
                    <?php echo renderFormLabel($fieldId, 'Phonetic / Reading (Optional)'); ?>
                    <input type="text" id="<?php echo $fieldId; ?>" name="reading" class="form-control" placeholder="Kana / phonetic reading">
                </div>
            </div>
            <div class="col-12 col-md-4">
                <div class="form-group">
                    <?php echo renderFormInput('mecard', 'tel', 'Phone Number', [
                        'type' => 'tel',
                        'placeholder' => '+1234567890',
                        'autocomplete' => 'tel',
                    ]); ?>
                </div>
            </div>
        </div>
        <div class="row">
            <div class="col-12 col-md-4">
                <div class="form-group">
                    <?php echo renderFormInput('mecard', 'email', 'Email Address', [
                        'type' => 'email',
                        'placeholder' => 'john.doe@example.com',
                        'autocomplete' => 'email',
                    ]); ?>
                </div>
            </div>
            <div class="col-12 col-md-4">
                <div class="form-group">
                    <?php echo renderFormInput('mecard', 'url', 'Website URL', [
                        'type' => 'url',
                        'placeholder' => 'https://example.com',
                        'autocomplete' => 'url',
                    ]); ?>
                </div>
            </div>
            <div class="col-12 col-md-4">
                <div class="form-group">
                    <?php echo renderFormInput('mecard', 'address', 'Address', [
                        'type' => 'text',
                        'placeholder' => '123 Main St, Springfield',
                        'autocomplete' => 'street-address',
                    ]); ?>
                </div>
            </div>
        </div>
        <div class="row">
            <div class="col-12 col-md-6">
                <div class="form-group">
                    <?php $fieldId = formScopedId('mecard', 'memo'); ?>
                    <?php echo renderFormLabel($fieldId, 'Memo / Note'); ?>
                    <input type="text" id="<?php echo $fieldId; ?>" name="memo" class="form-control" placeholder="Sales Director at Acme Corp">
                </div>
            </div>
        </div>
    </div>

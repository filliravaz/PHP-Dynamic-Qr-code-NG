<?php echo renderStaticQrFormOpen('mecard'); ?>
    <?php include BASE_PATH.'/forms/qrcode_options.php'; ?>
    <!-- Input forms -->
    <div class="col-sm-12 mb-2">
        <div class="alert alert-info py-2 px-3 small">
            <i class="fas fa-id-card mr-1"></i> <strong>MeCard</strong> is a compact mobile address book standard, widely supported across iOS and Android camera scanners.
        </div>
        <div class="row">
            <div class="col-12 col-md-4">
                <div class="form-group">
                    <?php $fieldId = formScopedId('mecard', 'name'); ?>
                    <?php echo renderFormLabel($fieldId, 'Full Name *'); ?>
                    <input type="text" id="<?php echo $fieldId; ?>" name="name" class="form-control" placeholder="Doe, John" required="required">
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
                    <?php $fieldId = formScopedId('mecard', 'tel'); ?>
                    <?php echo renderFormLabel($fieldId, 'Phone Number'); ?>
                    <input type="tel" id="<?php echo $fieldId; ?>" name="tel" class="form-control" placeholder="+1234567890">
                </div>
            </div>
        </div>
        <div class="row">
            <div class="col-12 col-md-4">
                <div class="form-group">
                    <?php $fieldId = formScopedId('mecard', 'email'); ?>
                    <?php echo renderFormLabel($fieldId, 'Email Address'); ?>
                    <input type="email" id="<?php echo $fieldId; ?>" name="email" class="form-control" placeholder="john.doe@example.com">
                </div>
            </div>
            <div class="col-12 col-md-4">
                <div class="form-group">
                    <?php $fieldId = formScopedId('mecard', 'url'); ?>
                    <?php echo renderFormLabel($fieldId, 'Website URL'); ?>
                    <input type="url" id="<?php echo $fieldId; ?>" name="url" class="form-control" placeholder="https://example.com">
                </div>
            </div>
            <div class="col-12 col-md-4">
                <div class="form-group">
                    <?php $fieldId = formScopedId('mecard', 'address'); ?>
                    <?php echo renderFormLabel($fieldId, 'Address'); ?>
                    <input type="text" id="<?php echo $fieldId; ?>" name="address" class="form-control" placeholder="123 Main St, Springfield">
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

    <div class="col-sm-12 mb-2">
        <div class="row">
            <div class="col-6 col-md-3">
                <button type="submit" class="btn btn-primary">Submit</button>
            </div>
        </div>
    </div>
</form>

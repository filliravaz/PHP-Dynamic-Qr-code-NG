<?php echo renderStaticQrFormOpen('sepa'); ?>
    <?php include BASE_PATH.'/forms/qrcode_options.php'; ?>
    <!-- Input forms -->
    <div class="col-sm-12 mb-2">
        <div class="alert alert-info py-2 px-3 small">
            <i class="fas fa-info-circle mr-1"></i> Standard European EPC Credit Transfer QR Code (EPC069-08), scannable by European banking applications.
        </div>
        <div class="row">
            <div class="col-12 col-md-6">
                <div class="form-group">
                    <?php $fieldId = formScopedId('sepa', 'name'); ?>
                    <?php echo renderFormLabel($fieldId, 'Beneficiary Name *'); ?>
                    <input type="text" id="<?php echo $fieldId; ?>" name="name" class="form-control" placeholder="John Doe or Acme Inc." maxlength="70" required="required">
                </div>
            </div>
            <div class="col-12 col-md-6">
                <div class="form-group">
                    <?php $fieldId = formScopedId('sepa', 'iban'); ?>
                    <?php echo renderFormLabel($fieldId, 'IBAN *'); ?>
                    <input type="text" id="<?php echo $fieldId; ?>" name="iban" class="form-control" placeholder="DE89 3704 0044 0532 0130 00" required="required">
                </div>
            </div>
        </div>
        <div class="row">
            <div class="col-12 col-md-4">
                <div class="form-group">
                    <?php $fieldId = formScopedId('sepa', 'bic'); ?>
                    <?php echo renderFormLabel($fieldId, 'BIC / SWIFT (Optional)'); ?>
                    <input type="text" id="<?php echo $fieldId; ?>" name="bic" class="form-control" placeholder="DEUTDEDDFXX" maxlength="11">
                </div>
            </div>
            <div class="col-12 col-md-3">
                <div class="form-group">
                    <?php $fieldId = formScopedId('sepa', 'amount'); ?>
                    <?php echo renderFormLabel($fieldId, 'Amount (EUR, Optional)'); ?>
                    <div class="input-group">
                        <div class="input-group-prepend">
                            <span class="input-group-text">€</span>
                        </div>
                        <input type="number" id="<?php echo $fieldId; ?>" step="0.01" min="0.01" name="amount" class="form-control" placeholder="49.99">
                    </div>
                </div>
            </div>
            <div class="col-12 col-md-5">
                <div class="form-group">
                    <?php $fieldId = formScopedId('sepa', 'remittance'); ?>
                    <?php echo renderFormLabel($fieldId, 'Remittance / Reason for Payment'); ?>
                    <input type="text" id="<?php echo $fieldId; ?>" name="remittance" class="form-control" placeholder="Invoice 2026-081" maxlength="140">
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

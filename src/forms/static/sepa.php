    <!-- Input forms -->
    <div class="col-sm-12 mb-2">
        <div class="alert alert-info py-2 px-3 small">
            <i class="fas fa-info-circle mr-1"></i> Standard European EPC Credit Transfer QR Code (EPC069-08), scannable by European banking applications.
        </div>
        <div class="row">
            <div class="col-12 col-md-6">
                <div class="form-group">
                    <?php echo renderFormInput('sepa', 'name', 'Beneficiary Name *', [
                        'type' => 'text',
                        'placeholder' => 'John Doe or Acme Inc.',
                        'maxlength' => 70,
                        'required' => true,
                        'autocomplete' => 'name',
                    ]); ?>
                </div>
            </div>
            <div class="col-12 col-md-6">
                <div class="form-group">
                    <?php $fieldId = formScopedId('sepa', 'iban'); ?>
                    <?php echo renderFormLabel($fieldId, 'IBAN', '', false, true); ?>
                    <input type="text" id="<?php echo $fieldId; ?>" name="iban" value="<?php echo htmlspecialchars(oldInputValue('iban'), ENT_QUOTES, 'UTF-8'); ?>" class="form-control<?php echo hasActiveFieldError('iban') ? ' is-invalid' : ''; ?>" placeholder="DE89 3704 0044 0532 0130 00" required="required" aria-required="true"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'iban'); ?>>
                    <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'iban'); ?>
                </div>
            </div>
        </div>
        <div class="row">
            <div class="col-12 col-md-4">
                <div class="form-group">
                    <?php $fieldId = formScopedId('sepa', 'bic'); ?>
                    <?php echo renderFormLabel($fieldId, 'BIC / SWIFT (Optional)'); ?>
                    <input type="text" id="<?php echo $fieldId; ?>" name="bic" value="<?php echo htmlspecialchars(oldInputValue('bic'), ENT_QUOTES, 'UTF-8'); ?>" class="form-control<?php echo hasActiveFieldError('bic') ? ' is-invalid' : ''; ?>" placeholder="DEUTDEDDFXX" maxlength="11"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'bic'); ?>>
                    <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'bic'); ?>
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
                        <input type="number" id="<?php echo $fieldId; ?>" step="0.01" min="0.01" name="amount" value="<?php echo htmlspecialchars(oldInputValue('amount'), ENT_QUOTES, 'UTF-8'); ?>" class="form-control<?php echo hasActiveFieldError('amount') ? ' is-invalid' : ''; ?>" placeholder="49.99"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'amount'); ?>>
                    </div>
                    <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'amount'); ?>
                </div>
            </div>
            <div class="col-12 col-md-5">
                <div class="form-group">
                    <?php $fieldId = formScopedId('sepa', 'remittance'); ?>
                    <?php echo renderFormLabel($fieldId, 'Remittance / Reason for Payment'); ?>
                    <input type="text" id="<?php echo $fieldId; ?>" name="remittance" value="<?php echo htmlspecialchars(oldInputValue('remittance'), ENT_QUOTES, 'UTF-8'); ?>" class="form-control<?php echo hasActiveFieldError('remittance') ? ' is-invalid' : ''; ?>" placeholder="Invoice 2026-081" maxlength="140"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'remittance'); ?>>
                    <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'remittance'); ?>
                </div>
            </div>
        </div>
    </div>

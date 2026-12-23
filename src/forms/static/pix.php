    <!-- Input forms -->
    <div class="col-sm-12 mb-2">
        <div class="alert alert-info py-2 px-3 small">
            <i class="fas fa-info-circle mr-1"></i> Standard Brazilian Pix QR Code (EMV BR Code compliant with Banco Central do Brasil).
        </div>
        <div class="row">
            <div class="col-12 col-md-4">
                <div class="form-group">
                    <?php $fieldId = formScopedId('pix', 'pix_key'); ?>
                    <?php echo renderFormLabel($fieldId, 'Pix Key (CPF, CNPJ, Email, Phone, EVP)', '', false, true); ?>
                    <input type="text" id="<?php echo $fieldId; ?>" name="pix_key" value="<?php echo htmlspecialchars(oldInputValue('pix_key'), ENT_QUOTES, 'UTF-8'); ?>" class="form-control<?php echo hasActiveFieldError('pix_key') ? ' is-invalid' : ''; ?>" placeholder="user@domain.com or +5511999999999" required="required" aria-required="true"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'pix_key'); ?>>
                    <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'pix_key'); ?>
                </div>
            </div>
            <div class="col-12 col-md-4">
                <div class="form-group">
                    <?php echo renderFormInput('pix', 'merchant_name', 'Receiver / Merchant Name *', [
                        'type' => 'text',
                        'placeholder' => 'Maria Silva',
                        'maxlength' => 25,
                        'required' => true,
                        'autocomplete' => 'name',
                    ]); ?>
                </div>
            </div>
            <div class="col-12 col-md-4">
                <div class="form-group">
                    <?php echo renderFormInput('pix', 'merchant_city', 'City *', [
                        'type' => 'text',
                        'placeholder' => 'SAO PAULO',
                        'maxlength' => 15,
                        'required' => true,
                        'autocomplete' => 'address-level2',
                    ]); ?>
                </div>
            </div>
        </div>
        <div class="row">
            <div class="col-12 col-md-4">
                <div class="form-group">
                    <?php $fieldId = formScopedId('pix', 'amount'); ?>
                    <?php echo renderFormLabel($fieldId, 'Amount (BRL, Optional)'); ?>
                    <div class="input-group">
                        <div class="input-group-prepend">
                            <span class="input-group-text">R$</span>
                        </div>
                        <input type="number" id="<?php echo $fieldId; ?>" step="0.01" min="0.01" name="amount" value="<?php echo htmlspecialchars(oldInputValue('amount'), ENT_QUOTES, 'UTF-8'); ?>" class="form-control<?php echo hasActiveFieldError('amount') ? ' is-invalid' : ''; ?>" placeholder="25.00"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'amount'); ?>>
                    </div>
                    <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'amount'); ?>
                </div>
            </div>
            <div class="col-12 col-md-4">
                <div class="form-group">
                    <?php $fieldId = formScopedId('pix', 'txid'); ?>
                    <?php echo renderFormLabel($fieldId, 'Transaction ID / Identifier (TxID, Optional)'); ?>
                    <input type="text" id="<?php echo $fieldId; ?>" name="txid" value="<?php echo htmlspecialchars(oldInputValue('txid'), ENT_QUOTES, 'UTF-8'); ?>" class="form-control<?php echo hasActiveFieldError('txid') ? ' is-invalid' : ''; ?>" placeholder="REF12345" maxlength="25"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'txid'); ?>>
                    <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'txid'); ?>
                </div>
            </div>
        </div>
    </div>

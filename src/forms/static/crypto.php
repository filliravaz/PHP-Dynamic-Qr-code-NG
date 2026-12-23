    <!-- Input forms -->
    <div class="col-sm-12 mb-2">
        <div class="row">
            <div class="col-12 col-md-3">
                <div class="form-group">
                    <?php $selectedCryptoCurrency = oldInputValue('currency', 'ethereum'); ?>
                    <?php echo renderFormLabel('crypto-currency-select', 'Cryptocurrency', '', false, true); ?>
                    <select name="currency" class="form-control<?php echo hasActiveFieldError('currency') ? ' is-invalid' : ''; ?>" id="crypto-currency-select" required aria-required="true"<?php echo renderFieldValidationAttrs('crypto-currency-select', getActiveFieldErrors(), 'currency'); ?>>
                        <option value="ethereum"<?php echo $selectedCryptoCurrency === 'ethereum' ? ' selected' : ''; ?>>Ethereum (ETH)</option>
                        <option value="solana"<?php echo $selectedCryptoCurrency === 'solana' ? ' selected' : ''; ?>>Solana (SOL)</option>
                        <option value="monero"<?php echo $selectedCryptoCurrency === 'monero' ? ' selected' : ''; ?>>Monero (XMR)</option>
                    </select>
                    <?php echo renderFieldErrorFeedback('crypto-currency-select', getActiveFieldErrors(), 'currency'); ?>
                </div>
            </div>
            <div class="col-12 col-md-6">
                <div class="form-group">
                    <?php $fieldId = formScopedId('crypto', 'address'); ?>
                    <?php echo renderFormLabel($fieldId, 'Wallet Address', '', false, true); ?>
                    <input type="text" id="<?php echo $fieldId; ?>" name="address" value="<?php echo htmlspecialchars(oldInputValue('address'), ENT_QUOTES, 'UTF-8'); ?>" class="form-control<?php echo hasActiveFieldError('address') ? ' is-invalid' : ''; ?>" placeholder="0x... or Solana/Monero public key" required="required" aria-required="true"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'address'); ?>>
                    <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'address'); ?>
                </div>
            </div>
            <div class="col-12 col-md-3">
                <div class="form-group">
                    <?php $fieldId = formScopedId('crypto', 'amount'); ?>
                    <?php echo renderFormLabel($fieldId, 'Amount (Optional)'); ?>
                    <input type="text" id="<?php echo $fieldId; ?>" name="amount" value="<?php echo htmlspecialchars(oldInputValue('amount'), ENT_QUOTES, 'UTF-8'); ?>" class="form-control<?php echo hasActiveFieldError('amount') ? ' is-invalid' : ''; ?>" placeholder="0.05"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'amount'); ?>>
                    <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'amount'); ?>
                </div>
            </div>
        </div>
        <div class="row">
            <div class="col-12 col-md-6">
                <div class="form-group">
                    <?php $fieldId = formScopedId('crypto', 'message'); ?>
                    <?php echo renderFormLabel($fieldId, 'Payment Message / Note (Optional)'); ?>
                    <input type="text" id="<?php echo $fieldId; ?>" name="message" value="<?php echo htmlspecialchars(oldInputValue('message'), ENT_QUOTES, 'UTF-8'); ?>" class="form-control<?php echo hasActiveFieldError('message') ? ' is-invalid' : ''; ?>" placeholder="Invoice #1042"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'message'); ?>>
                    <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'message'); ?>
                </div>
            </div>
        </div>
    </div>

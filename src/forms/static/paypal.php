<!-- Input forms -->
<div class="col-sm-12 mb-2">
    <div class="row">

    <div class="col-6 col-md-4">
        <div class="form-group">
            <?php $fieldId = formScopedId('paypal', 'payment_type'); $selectedPaymentType = oldInputValue('payment_type', '_click'); ?>
            <?php echo renderFormLabel($fieldId, 'Payment type', '', false, true); ?>
            <select id="<?php echo $fieldId; ?>" name="payment_type" class="form-control<?php echo hasActiveFieldError('payment_type') ? ' is-invalid' : ''; ?>" required aria-required="true"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'payment_type'); ?>>
                  <option value="_click"<?php echo $selectedPaymentType === '_click' ? ' selected' : ''; ?>>Buy now</option>
                  <option value="_cart"<?php echo $selectedPaymentType === '_cart' ? ' selected' : ''; ?>>Add to cart</option>
                  <option value="_donations"<?php echo $selectedPaymentType === '_donations' ? ' selected' : ''; ?>>Donations</option>
            </select>
            <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'payment_type'); ?>
        </div>
    </div>
    
    <div class="col-6 col-md-4">
        <div class="form-group">
            <?php echo renderFormInput('paypal', 'email', 'Email', [
                'type' => 'email',
                'value' => '',
                'placeholder' => '',
                'autocomplete' => 'email',
                'required' => true,
            ]); ?>
        </div>
    </div>
    </div>
</div>

<div class="col-sm-12 mb-2">
    <div class="row">
        
        <div class="col-6 col-md-4">
            <div class="form-group">
                <?php $fieldId = formScopedId('paypal', 'item_name'); ?>
                <?php echo renderFormLabel($fieldId, 'Item name', '', false, true); ?>
                <input type="text" id="<?php echo $fieldId; ?>" name="item_name" value="<?php echo htmlspecialchars(oldInputValue('item_name'), ENT_QUOTES, 'UTF-8'); ?>" placeholder="" class="form-control<?php echo hasActiveFieldError('item_name') ? ' is-invalid' : ''; ?>" required aria-required="true"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'item_name'); ?>>
                <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'item_name'); ?>
            </div>
        </div>
        
        <div class="col-6 col-md-4">
            <div class="form-group">
                <?php $fieldId = formScopedId('paypal', 'item_id'); ?>
                <?php echo renderFormLabel($fieldId, 'Item ID'); ?>
                <input type="text" id="<?php echo $fieldId; ?>" name="item_id" value="<?php echo htmlspecialchars(oldInputValue('item_id'), ENT_QUOTES, 'UTF-8'); ?>" placeholder="" class="form-control<?php echo hasActiveFieldError('item_id') ? ' is-invalid' : ''; ?>"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'item_id'); ?>>
                <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'item_id'); ?>
            </div>
        </div>
        
    </div>
</div>

<div class="col-sm-12 mb-2">
    <div class="row">
        
        <div class="col-6 col-md-2">
            <div class="form-group">
                <?php echo renderFormLabel('paypal_amount', 'Amount', '', false, true); ?>
                <input type="number" step="0.01" min="0" name="amount" id="paypal_amount" value="<?php echo htmlspecialchars(oldInputValue('amount'), ENT_QUOTES, 'UTF-8'); ?>" placeholder="" class="form-control<?php echo hasActiveFieldError('amount') ? ' is-invalid' : ''; ?>" required aria-required="true"<?php echo renderFieldValidationAttrs('paypal_amount', getActiveFieldErrors(), 'amount'); ?>>
                <?php echo renderFieldErrorFeedback('paypal_amount', getActiveFieldErrors(), 'amount'); ?>
            </div>
        </div>
        
        <div class="col-6 col-md-2">
        <div class="form-group">
            <?php $selectedPaypalCurrency = oldInputValue('currency', 'USD'); ?>
            <?php echo renderFormLabel('paypal_currency', 'Currency', '', false, true); ?>
            <select name="currency" id="paypal_currency" class="form-control<?php echo hasActiveFieldError('currency') ? ' is-invalid' : ''; ?>" required aria-required="true"<?php echo renderFieldValidationAttrs('paypal_currency', getActiveFieldErrors(), 'currency'); ?>>
                  <?php foreach (['USD', 'EUR', 'AUD', 'CAD', 'CZK', 'DKK', 'HKD', 'HUF', 'JPY', 'NOK', 'NZD', 'PLN', 'GBP', 'SGD', 'SEK'] as $currCode): ?>
                  <option value="<?php echo $currCode; ?>"<?php echo $selectedPaypalCurrency === $currCode ? ' selected' : ''; ?>><?php echo $currCode; ?></option>
                  <?php endforeach; ?>
            </select>
            <?php echo renderFieldErrorFeedback('paypal_currency', getActiveFieldErrors(), 'currency'); ?>
        </div>
        </div>
    
        <div class="col-6 col-md-2">
            <div class="form-group">
                <?php echo renderFormLabel('paypal_shipping', 'Shipping'); ?>
                <input type="number" step="0.01" min="0" name="shipping" id="paypal_shipping" value="<?php echo htmlspecialchars(oldInputValue('shipping'), ENT_QUOTES, 'UTF-8'); ?>" placeholder="" class="form-control<?php echo hasActiveFieldError('shipping') ? ' is-invalid' : ''; ?>"<?php echo renderFieldValidationAttrs('paypal_shipping', getActiveFieldErrors(), 'shipping'); ?>>
                <?php echo renderFieldErrorFeedback('paypal_shipping', getActiveFieldErrors(), 'shipping'); ?>
            </div>
        </div>
        
        <div class="col-6 col-md-2">
            <div class="form-group">
                <?php $fieldId = formScopedId('paypal', 'tax_rate'); ?>
                <?php echo renderFormLabel($fieldId, 'Tax rate'); ?>
                <div class="input-group">
                    <input type="text" id="<?php echo $fieldId; ?>" name="tax_rate" value="<?php echo htmlspecialchars(oldInputValue('tax_rate'), ENT_QUOTES, 'UTF-8'); ?>" placeholder="" class="form-control<?php echo hasActiveFieldError('tax_rate') ? ' is-invalid' : ''; ?>"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'tax_rate'); ?>>
                    <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-percent"></i></span>
                    </div>
                </div>
                <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'tax_rate'); ?>
            </div>
        </div>
        
    </div>
</div>

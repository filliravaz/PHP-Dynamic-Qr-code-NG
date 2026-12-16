<!-- Input forms -->
<div class="col-sm-12 mb-2">
    <div class="row">

    <div class="col-6 col-md-4">
        <div class="form-group">
            <?php $fieldId = formScopedId('paypal', 'payment_type'); ?>
            <?php echo renderFormLabel($fieldId, 'Payment type', '', false, true); ?>
            <select id="<?php echo $fieldId; ?>" name="payment_type" class="form-control" required aria-required="true">
                  <option value="_click" selected>Buy now</option>
                  <option value="_cart">Add to cart</option>
                  <option value="_donations">Donations</option>
            </select>
        </div>
    </div>
    
    <div class="col-6 col-md-4">
        <div class="form-group">
            <?php $fieldId = formScopedId('paypal', 'email'); ?>
            <?php echo renderFormLabel($fieldId, 'Email', '', false, true); ?>
            <input type="email" id="<?php echo $fieldId; ?>" name="email" value="" placeholder="" class="form-control" required aria-required="true">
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
                <input type="text" id="<?php echo $fieldId; ?>" name="item_name" value="" placeholder="" class="form-control" required aria-required="true">
            </div>
        </div>
        
        <div class="col-6 col-md-4">
            <div class="form-group">
                <?php $fieldId = formScopedId('paypal', 'item_id'); ?>
                <?php echo renderFormLabel($fieldId, 'Item ID'); ?>
                <input type="text" id="<?php echo $fieldId; ?>" name="item_id" value="" placeholder="" class="form-control">
            </div>
        </div>
        
    </div>
</div>

<div class="col-sm-12 mb-2">
    <div class="row">
        
        <div class="col-6 col-md-2">
            <div class="form-group">
                <?php echo renderFormLabel('paypal_amount', 'Amount', '', false, true); ?>
                <input type="number" step="0.01" min="0" name="amount" id="paypal_amount" value="" placeholder="" class="form-control" required aria-required="true">
            </div>
        </div>
        
        <div class="col-6 col-md-2">
        <div class="form-group">
            <?php echo renderFormLabel('paypal_currency', 'Currency', '', false, true); ?>
            <select name="currency" id="paypal_currency" class="form-control" required aria-required="true">
                  <option value="USD" selected>USD</option>
                  <option value="EUR">EUR</option>
                  <option value="AUD">AUD</option>
                  <option value="CAD">CAD</option>
                  <option value="CZK">CZK</option>
                  <option value="DKK">DKK</option>
                  <option value="HKD">HKD</option>
                  <option value="HUF">HUF</option>
                  <option value="JPY">JPY</option>
                  <option value="NOK">NOK</option>
                  <option value="NZD">NZD</option>
                  <option value="PLN">PLN</option>
                  <option value="GBP">GBP</option>
                  <option value="SGD">SGD</option>
                  <option value="SEK">SEK</option>
            </select>
        </div>
        </div>
    
        <div class="col-6 col-md-2">
            <div class="form-group">
                <?php echo renderFormLabel('paypal_shipping', 'Shipping'); ?>
                <input type="number" step="0.01" min="0" name="shipping" id="paypal_shipping" value="" placeholder="" class="form-control">
            </div>
        </div>
        
        <div class="col-6 col-md-2">
            <div class="form-group">
                <?php $fieldId = formScopedId('paypal', 'tax_rate'); ?>
                <?php echo renderFormLabel($fieldId, 'Tax rate'); ?>
                <div class="input-group">
                    <input type="text" id="<?php echo $fieldId; ?>" name="tax_rate" value="" placeholder="" class="form-control">
                    <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-percent"></i></span>
                    </div>
                </div>
            </div>
        </div>
        
    </div>
</div>

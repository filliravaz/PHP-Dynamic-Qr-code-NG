<?php echo renderStaticQrFormOpen('paypal'); ?>
    <?php include BASE_PATH.'/forms/qrcode_options.php'; ?>
<!-- Input forms -->
<div class="col-sm-12 mb-2">
    <div class="row">

    <div class="col-6 col-md-4">
        <div class="form-group">
            <?php $fieldId = formScopedId('paypal', 'payment_type'); ?>
            <?php echo renderFormLabel($fieldId, 'Payment type *'); ?>
            <select id="<?php echo $fieldId; ?>" name="payment_type" class="form-control">
                  <option value="_click" selected>Buy now</option>
                  <option value="_cart">Add to cart</option>
                  <option value="_donations">Donations</option>
            </select>
        </div>
    </div>
    
    <div class="col-6 col-md-4">
        <div class="form-group">
            <?php $fieldId = formScopedId('paypal', 'email'); ?>
            <?php echo renderFormLabel($fieldId, 'Email *'); ?>
            <input type="email" id="<?php echo $fieldId; ?>" name="email" value="" placeholder="" class="form-control">
        </div>
    </div>
    </div>
</div>

<div class="col-sm-12 mb-2">
    <div class="row">
        
        <div class="col-6 col-md-4">
            <div class="form-group">
                <?php $fieldId = formScopedId('paypal', 'item_name'); ?>
                <?php echo renderFormLabel($fieldId, 'Item name *'); ?>
                <input type="text" id="<?php echo $fieldId; ?>" name="item_name" value="" placeholder="" class="form-control">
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
                <?php echo renderFormLabel('paypal_amount', 'Amount *'); ?>
                <input type="number" step="0.01" min="0" name="amount" id="paypal_amount" value="" placeholder="" class="form-control">
            </div>
        </div>
        
        <div class="col-6 col-md-2">
        <div class="form-group">
            <?php echo renderFormLabel('paypal_currency', 'Currency *'); ?>
            <select name="currency" id="paypal_currency" class="form-control">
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

<div class="col-sm-12 mb-2">
    <div class="row">
        <div class="col-6 col-md-3">
            <button type="submit" class="btn btn-primary">Submit</button>
        </div>    
    </div>
</div>
                
</form>
<script nonce="<?php echo cspNonce(); ?>">
document.addEventListener('DOMContentLoaded', function() {
    var currencySelect = document.getElementById('paypal_currency');
    var amountInput = document.getElementById('paypal_amount');
    var shippingInput = document.getElementById('paypal_shipping');
    if (!currencySelect || !amountInput || !shippingInput) return;

    var zeroDecimalCurrencies = ['HUF', 'JPY'];
    function updatePrecision() {
        var curr = currencySelect.value;
        var step = zeroDecimalCurrencies.indexOf(curr) !== -1 ? '1' : '0.01';
        amountInput.setAttribute('step', step);
        shippingInput.setAttribute('step', step);
    }
    currencySelect.addEventListener('change', updatePrecision);
    updatePrecision();
});
</script>

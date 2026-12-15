<?php echo renderStaticQrFormOpen('crypto'); ?>
    <?php include BASE_PATH.'/forms/qrcode_options.php'; ?>
    <!-- Input forms -->
    <div class="col-sm-12 mb-2">
        <div class="row">
            <div class="col-12 col-md-3">
                <div class="form-group">
                    <?php echo renderFormLabel('crypto-currency-select', 'Cryptocurrency *'); ?>
                    <select name="currency" class="form-control" id="crypto-currency-select">
                        <option value="ethereum">Ethereum (ETH)</option>
                        <option value="solana">Solana (SOL)</option>
                        <option value="monero">Monero (XMR)</option>
                    </select>
                </div>
            </div>
            <div class="col-12 col-md-6">
                <div class="form-group">
                    <?php $fieldId = formScopedId('crypto', 'address'); ?>
                    <?php echo renderFormLabel($fieldId, 'Wallet Address *'); ?>
                    <input type="text" id="<?php echo $fieldId; ?>" name="address" class="form-control" placeholder="0x... or Solana/Monero public key" required="required">
                </div>
            </div>
            <div class="col-12 col-md-3">
                <div class="form-group">
                    <?php $fieldId = formScopedId('crypto', 'amount'); ?>
                    <?php echo renderFormLabel($fieldId, 'Amount (Optional)'); ?>
                    <input type="text" id="<?php echo $fieldId; ?>" name="amount" class="form-control" placeholder="0.05">
                </div>
            </div>
        </div>
        <div class="row">
            <div class="col-12 col-md-6">
                <div class="form-group">
                    <?php $fieldId = formScopedId('crypto', 'message'); ?>
                    <?php echo renderFormLabel($fieldId, 'Payment Message / Note (Optional)'); ?>
                    <input type="text" id="<?php echo $fieldId; ?>" name="message" class="form-control" placeholder="Invoice #1042">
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

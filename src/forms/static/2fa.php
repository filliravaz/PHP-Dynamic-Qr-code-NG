<?php echo renderStaticQrFormOpen('2fa'); ?>
    <?php include BASE_PATH.'/forms/qrcode_options.php'; ?>
<!-- Input forms -->
<div class="col-sm-12 mb-2">
    <div class="row">

    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('twofa', 'algorithms'); ?>
            <?php echo renderFormLabel($fieldId, 'Type *'); ?>
            <select id="<?php echo $fieldId; ?>" name="algorithms" class="form-control">
                <option value="totp" Selected>Time based</option>
                <option value="hotp">Counter based</option>
            </select>
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('twofa', 'secret'); ?>
            <?php echo renderFormLabel($fieldId, 'Secret *'); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="secret" value="" placeholder="" class="form-control">
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('twofa', 'label'); ?>
            <?php echo renderFormLabel($fieldId, 'Label *'); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="label" value="" placeholder="" class="form-control">
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('twofa', 'issuer'); ?>
            <?php echo renderFormLabel($fieldId, 'Issuer'); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="issuer" value="" placeholder="" class="form-control">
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

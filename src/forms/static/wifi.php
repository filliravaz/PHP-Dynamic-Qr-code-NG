<?php echo renderStaticQrFormOpen('wifi'); ?>
    <?php include BASE_PATH.'/forms/qrcode_options.php'; ?>
<!-- Input forms -->
<div class="col-sm-12 mb-2">
    <div class="row">

    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('wifi', 'encryption'); ?>
            <?php echo renderFormLabel($fieldId, 'Encryption *'); ?>
            <select id="<?php echo $fieldId; ?>" name="encryption" class="form-control">
                <option value="WPA" Selected>WPA/WPA2</option>
                <option value="WEP">WEP</option>
                <option value="nopass">None</option>
            </select>
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('wifi', 'ssid'); ?>
            <?php echo renderFormLabel($fieldId, 'SSID *'); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="ssid" value="" placeholder="" class="form-control">
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('wifi', 'password'); ?>
            <?php echo renderFormLabel($fieldId, 'Password'); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="password" value="" placeholder="" class="form-control">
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

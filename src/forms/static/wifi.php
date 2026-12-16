<!-- Input forms -->
<div class="col-sm-12 mb-2">
    <div class="row">

    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('wifi', 'encryption'); ?>
            <?php echo renderFormLabel($fieldId, 'Encryption', '', false, true); ?>
            <select id="<?php echo $fieldId; ?>" name="encryption" class="form-control" required aria-required="true">
                <option value="WPA" Selected>WPA/WPA2</option>
                <option value="WEP">WEP</option>
                <option value="nopass">None</option>
            </select>
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('wifi', 'ssid'); ?>
            <?php echo renderFormLabel($fieldId, 'SSID', '', false, true); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="ssid" value="" placeholder="" class="form-control" required aria-required="true">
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

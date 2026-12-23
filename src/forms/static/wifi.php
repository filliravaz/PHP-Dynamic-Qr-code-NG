<!-- Input forms -->
<div class="col-sm-12 mb-2">
    <div class="row">

    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('wifi', 'encryption'); $selectedEncryption = oldInputValue('encryption', 'WPA'); ?>
            <?php echo renderFormLabel($fieldId, 'Encryption', '', false, true); ?>
            <select id="<?php echo $fieldId; ?>" name="encryption" class="form-control<?php echo hasActiveFieldError('encryption') ? ' is-invalid' : ''; ?>" required aria-required="true"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'encryption'); ?>>
                <option value="WPA"<?php echo $selectedEncryption === 'WPA' ? ' selected' : ''; ?>>WPA/WPA2</option>
                <option value="WEP"<?php echo $selectedEncryption === 'WEP' ? ' selected' : ''; ?>>WEP</option>
                <option value="nopass"<?php echo $selectedEncryption === 'nopass' ? ' selected' : ''; ?>>None</option>
            </select>
            <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'encryption'); ?>
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('wifi', 'ssid'); ?>
            <?php echo renderFormLabel($fieldId, 'SSID', '', false, true); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="ssid" value="<?php echo htmlspecialchars(oldInputValue('ssid'), ENT_QUOTES, 'UTF-8'); ?>" placeholder="" class="form-control<?php echo hasActiveFieldError('ssid') ? ' is-invalid' : ''; ?>" required aria-required="true"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'ssid'); ?>>
            <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'ssid'); ?>
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('wifi', 'password'); ?>
            <?php echo renderFormLabel($fieldId, 'Password'); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="password" value="" placeholder="" class="form-control<?php echo hasActiveFieldError('password') ? ' is-invalid' : ''; ?>"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'password'); ?>>
            <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'password'); ?>
        </div>
    </div>
    </div>
</div>

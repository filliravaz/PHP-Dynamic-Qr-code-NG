<!-- Input forms -->
    <div class="col-sm-4">
        <div class="form-group">
            <?php $fieldId = formScopedId('location', 'latitude'); ?>
            <?php echo renderFormLabel($fieldId, 'Latitude', '', false, true); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="latitude" value="<?php echo htmlspecialchars(oldInputValue('latitude'), ENT_QUOTES, 'UTF-8'); ?>" placeholder="40.7127753" class="form-control<?php echo hasActiveFieldError('latitude') ? ' is-invalid' : ''; ?>" required aria-required="true"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'latitude'); ?>>
            <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'latitude'); ?>
        </div>
    </div>
    
    <div class="col-sm-4">
        <div class="form-group">
            <?php $fieldId = formScopedId('location', 'longitude'); ?>
            <?php echo renderFormLabel($fieldId, 'Longitude', '', false, true); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="longitude" value="<?php echo htmlspecialchars(oldInputValue('longitude'), ENT_QUOTES, 'UTF-8'); ?>" placeholder="-74.0059728" class="form-control<?php echo hasActiveFieldError('longitude') ? ' is-invalid' : ''; ?>" required aria-required="true"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'longitude'); ?>>
            <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'longitude'); ?>
        </div>
    </div>

<!-- Input forms -->
<div class="col-sm-12 mb-2">
    <div class="row">

    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('twofa', 'algorithms'); $selectedAlgorithm = oldInputValue('algorithms', 'totp'); ?>
            <?php echo renderFormLabel($fieldId, 'Type', '', false, true); ?>
            <select id="<?php echo $fieldId; ?>" name="algorithms" class="form-control<?php echo hasActiveFieldError('algorithms') ? ' is-invalid' : ''; ?>" required aria-required="true"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'algorithms'); ?>>
                <option value="totp"<?php echo $selectedAlgorithm === 'totp' ? ' selected' : ''; ?>>Time based</option>
                <option value="hotp"<?php echo $selectedAlgorithm === 'hotp' ? ' selected' : ''; ?>>Counter based</option>
            </select>
            <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'algorithms'); ?>
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('twofa', 'secret'); ?>
            <?php echo renderFormLabel($fieldId, 'Secret', '', false, true); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="secret" value="<?php echo htmlspecialchars(oldInputValue('secret'), ENT_QUOTES, 'UTF-8'); ?>" placeholder="" class="form-control<?php echo hasActiveFieldError('secret') ? ' is-invalid' : ''; ?>" required aria-required="true"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'secret'); ?>>
            <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'secret'); ?>
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('twofa', 'label'); ?>
            <?php echo renderFormLabel($fieldId, 'Label', '', false, true); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="label" value="<?php echo htmlspecialchars(oldInputValue('label'), ENT_QUOTES, 'UTF-8'); ?>" placeholder="" class="form-control<?php echo hasActiveFieldError('label') ? ' is-invalid' : ''; ?>" required aria-required="true"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'label'); ?>>
            <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'label'); ?>
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('twofa', 'issuer'); ?>
            <?php echo renderFormLabel($fieldId, 'Issuer'); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="issuer" value="<?php echo htmlspecialchars(oldInputValue('issuer'), ENT_QUOTES, 'UTF-8'); ?>" placeholder="" class="form-control<?php echo hasActiveFieldError('issuer') ? ' is-invalid' : ''; ?>"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'issuer'); ?>>
            <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'issuer'); ?>
        </div>
    </div>
    </div>
</div>

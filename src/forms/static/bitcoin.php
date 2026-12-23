 <!-- Input forms -->   
<div class="col-sm-12 mb-2">
    <div class="row">

    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('bitcoin', 'address'); ?>
            <?php echo renderFormLabel($fieldId, 'BTC address', '', false, true); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="address" value="<?php echo htmlspecialchars(oldInputValue('address'), ENT_QUOTES, 'UTF-8'); ?>" placeholder="" class="form-control<?php echo hasActiveFieldError('address') ? ' is-invalid' : ''; ?>" required aria-required="true"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'address'); ?>>
            <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'address'); ?>
        </div>
    </div>
    
    <div class="col-6 col-md-3">
            <div class="form-group">
                <?php $fieldId = formScopedId('bitcoin', 'amount'); ?>
                <?php echo renderFormLabel($fieldId, 'Amount', '', false, true); ?>
                <div class="input-group">
                    <input type="number" id="<?php echo $fieldId; ?>" name="amount" value="<?php echo htmlspecialchars(oldInputValue('amount'), ENT_QUOTES, 'UTF-8'); ?>" placeholder="" class="form-control<?php echo hasActiveFieldError('amount') ? ' is-invalid' : ''; ?>" step="0.00000001" min="0.00000001" required aria-required="true"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'amount'); ?>>
                    <div class="input-group-append">
                        <span class="input-group-text"><i class="fab fa-bitcoin"></i></span>
                    </div>
                </div>
                <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'amount'); ?>
            </div>
        </div>
        
    </div>
</div>

<div class="col-sm-12 mb-2">
    <div class="row">

    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('bitcoin', 'label'); ?>
            <?php echo renderFormLabel($fieldId, 'Label'); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="label" value="<?php echo htmlspecialchars(oldInputValue('label'), ENT_QUOTES, 'UTF-8'); ?>" placeholder="Item name" class="form-control<?php echo hasActiveFieldError('label') ? ' is-invalid' : ''; ?>"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'label'); ?>>
            <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'label'); ?>
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('bitcoin', 'message'); ?>
            <?php echo renderFormLabel($fieldId, 'Message'); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="message" value="<?php echo htmlspecialchars(oldInputValue('message'), ENT_QUOTES, 'UTF-8'); ?>" placeholder="" class="form-control<?php echo hasActiveFieldError('message') ? ' is-invalid' : ''; ?>"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'message'); ?>>
            <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'message'); ?>
        </div>
    </div>
    
    </div>
</div>

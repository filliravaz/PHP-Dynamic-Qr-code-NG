 <!-- Input forms -->   
<div class="col-sm-12 mb-2">
    <div class="row">

    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('bitcoin', 'address'); ?>
            <?php echo renderFormLabel($fieldId, 'BTC address', '', false, true); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="address" value="" placeholder="" class="form-control" required aria-required="true">
        </div>
    </div>
    
    <div class="col-6 col-md-3">
            <div class="form-group">
                <?php $fieldId = formScopedId('bitcoin', 'amount'); ?>
                <?php echo renderFormLabel($fieldId, 'Amount', '', false, true); ?>
                <div class="input-group">
                    <input type="number" id="<?php echo $fieldId; ?>" name="amount" value="" placeholder="" class="form-control" step="0.00000001" min="0.00000001" required aria-required="true">
                    <div class="input-group-append">
                        <span class="input-group-text"><i class="fab fa-bitcoin"></i></span>
                    </div>
                </div>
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
            <input type="text" id="<?php echo $fieldId; ?>" name="label" value="" placeholder="Item name" class="form-control">
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('bitcoin', 'message'); ?>
            <?php echo renderFormLabel($fieldId, 'Message'); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="message" value="" placeholder="" class="form-control">
        </div>
    </div>
    
    </div>
</div>

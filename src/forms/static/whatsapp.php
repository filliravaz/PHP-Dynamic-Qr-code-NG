<!-- Input forms -->
<div class="col-sm-12 mb-2">
    <div class="row">
    <?php echo renderPhoneFieldPair('whatsapp'); ?>
    </div>
</div>

<div class="col-sm-6">
        <div class="form-group">
            <?php $fieldId = formScopedId('whatsapp', 'message'); ?>
            <?php echo renderFormLabel($fieldId, 'Message', '', false, true); ?>
            <textarea id="<?php echo $fieldId; ?>" class="form-control" name="message" rows="5" placeholder="" required aria-required="true"></textarea>
        </div>
    </div>

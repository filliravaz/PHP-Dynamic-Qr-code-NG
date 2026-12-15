<!-- Input forms -->
<div class="col-sm-12 mb-2">
    <div class="row">

    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('whatsapp', 'country_code'); ?>
            <?php echo renderFormLabel($fieldId, 'Country Code *'); ?>
            <select id="<?php echo $fieldId; ?>" name="country_code" class="form-control" data-country-code-select="1"></select>
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('whatsapp', 'phone_number'); ?>
            <?php echo renderFormLabel($fieldId, 'Phone number *'); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="phone_number" value="" placeholder="" class="form-control">
        </div>
    </div>
    </div>
</div>

<div class="col-sm-6">
        <div class="form-group">
            <?php $fieldId = formScopedId('whatsapp', 'message'); ?>
            <?php echo renderFormLabel($fieldId, 'Message *'); ?>
            <textarea id="<?php echo $fieldId; ?>" class="form-control" name="message" rows="5" placeholder=""></textarea>
        </div>
    </div>

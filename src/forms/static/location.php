<!-- Input forms -->
    <div class="col-sm-4">
        <div class="form-group">
            <?php $fieldId = formScopedId('location', 'latitude'); ?>
            <?php echo renderFormLabel($fieldId, 'Latitude', '', false, true); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="latitude" value="" placeholder="40.7127753" class="form-control" required aria-required="true">
        </div>
    </div>
    
    <div class="col-sm-4">
        <div class="form-group">
            <?php $fieldId = formScopedId('location', 'longitude'); ?>
            <?php echo renderFormLabel($fieldId, 'Longitude', '', false, true); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="longitude" value="" placeholder="-74.0059728" class="form-control" required aria-required="true">
        </div>
    </div>

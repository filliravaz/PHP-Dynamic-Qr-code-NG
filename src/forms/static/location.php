<?php echo renderStaticQrFormOpen('location'); ?>
    <?php include BASE_PATH.'/forms/qrcode_options.php'; ?>
<!-- Input forms -->
    <div class="col-sm-4">
        <div class="form-group">
            <?php $fieldId = formScopedId('location', 'latitude'); ?>
            <?php echo renderFormLabel($fieldId, 'Latitude *'); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="latitude" value="" placeholder="40.7127753" class="form-control">
        </div>
    </div>
    
    <div class="col-sm-4">
        <div class="form-group">
            <?php $fieldId = formScopedId('location', 'longitude'); ?>
            <?php echo renderFormLabel($fieldId, 'Longitude *'); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="longitude" value="" placeholder="-74.0059728" class="form-control">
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

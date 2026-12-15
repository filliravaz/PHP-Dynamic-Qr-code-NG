<?php echo renderStaticQrFormOpen('skype'); ?>
    <?php include BASE_PATH.'/forms/qrcode_options.php'; ?>
<!-- Input forms -->
    <div class="col-sm-4">
        <div class="form-group">
            <?php $fieldId = formScopedId('skype', 'username'); ?>
            <?php echo renderFormLabel($fieldId, 'Skype username *'); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="skype_username" value="" placeholder="" class="form-control">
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

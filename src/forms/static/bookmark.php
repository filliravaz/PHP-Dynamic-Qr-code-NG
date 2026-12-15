<?php echo renderStaticQrFormOpen('bookmark'); ?>
    <?php include BASE_PATH.'/forms/qrcode_options.php'; ?>
<!-- Input forms -->
<div class="col-sm-12 mb-2">
    <div class="row">
        <div class="col-6 col-md-3">
            <div class="form-group">
                <?php $fieldId = formScopedId('bookmark', 'url'); ?>
                <?php echo renderFormLabel($fieldId, 'URL *'); ?>
                <input type="text" id="<?php echo $fieldId; ?>" name="url" value="" placeholder="" class="form-control">
            </div>
        </div>

        <div class="col-6 col-md-3">
            <div class="form-group">
                <?php $fieldId = formScopedId('bookmark', 'title'); ?>
                <?php echo renderFormLabel($fieldId, 'Title'); ?>
                <input type="text" id="<?php echo $fieldId; ?>" name="title" value="" placeholder="" class="form-control">
            </div>
        </div>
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

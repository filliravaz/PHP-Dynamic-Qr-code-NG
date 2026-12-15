<?php echo renderStaticQrFormOpen('text'); ?>
    <?php include BASE_PATH.'/forms/qrcode_options.php'; ?>
<!-- Input forms -->
    <div class="col-sm-6">
        <div class="form-group">
            <?php $fieldId = formScopedId('text', 'text'); ?>
            <?php echo renderFormLabel($fieldId, 'Text *'); ?>
            <textarea id="<?php echo $fieldId; ?>" class="form-control" name="text" rows="5" placeholder=""></textarea>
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

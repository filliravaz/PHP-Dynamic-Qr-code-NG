<?php echo renderStaticQrFormOpen('event'); ?>
    <?php include BASE_PATH.'/forms/qrcode_options.php'; ?>
<!-- Input forms -->
<div class="col-sm-4">
	<div class="form-group">
		<?php $fieldId = formScopedId('event', 'title'); ?>
		<?php echo renderFormLabel($fieldId, 'Title: *'); ?>
		<input type="text" id="<?php echo $fieldId; ?>" name="title" value="" placeholder="" class="form-control">
	</div>
</div>

<div class="col-sm-12 mb-2">
    <div class="row">
   
        <div class="col-6 col-md-4">
            <div class="form-group">
                <?php echo renderFormLabel('start', 'Date start: *'); ?>
                <div class="input-group">
                    <div class="input-group-prepend">
                      <span class="input-group-text"><i class="far fa-clock"></i></span>
                    </div>
                    <input type="text" name="start" value="" class="form-control float-right" id="start">
                </div><!-- /.input group -->
            </div>
        </div>
        
        <div class="col-6 col-md-4">
            <div class="form-group">
                <?php echo renderFormLabel('end', 'Date end: *'); ?>
                <div class="input-group">
                    <div class="input-group-prepend">
                      <span class="input-group-text"><i class="far fa-clock"></i></span>
                    </div>
                    <input type="text" name="end" value="" class="form-control float-right" id="end">
                </div><!-- /.input group -->
            </div>
        </div>

		<div class="col-6 col-md-3">
			<div class="form-group">
				<?php $fieldId = formScopedId('event', 'timezone'); ?>
				<?php echo renderFormLabel($fieldId, 'Time zone *'); ?>
				<select id="<?php echo $fieldId; ?>" name="timezone" class="form-control">
				<?php include BASE_PATH . '/forms/static/timezones.html'; ?> 
				</select>
			</div>
		</div>
    </div>
</div>

<div class="col-sm-12 mb-2">
    <div class="row">
        <div class="col-6 col-md-3">
            <div class="form-group">
                <?php $fieldId = formScopedId('event', 'location'); ?>
                <?php echo renderFormLabel($fieldId, 'Location:'); ?>
                <input type="text" id="<?php echo $fieldId; ?>" name="location" value="" placeholder="" class="form-control">
            </div>
        </div>
    
        <div class="col-6 col-md-5">
            <div class="form-group">
                <?php $fieldId = formScopedId('event', 'description'); ?>
                <?php echo renderFormLabel($fieldId, 'Event description'); ?>
                <input type="text" id="<?php echo $fieldId; ?>" name="description" value="" placeholder="" class="form-control">
            </div>
        </div>
        
        <div class="col-6 col-md-3">
            <div class="form-group">
                <?php $fieldId = formScopedId('event', 'url'); ?>
                <?php echo renderFormLabel($fieldId, 'URL:'); ?>
                <input type="url" id="<?php echo $fieldId; ?>" name="url" value="" placeholder="" class="form-control">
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

<!-- Input forms -->
<div class="col-sm-4">
	<div class="form-group">
		<?php $fieldId = formScopedId('event', 'title'); ?>
		<?php echo renderFormLabel($fieldId, 'Title:', '', false, true); ?>
		<input type="text" id="<?php echo $fieldId; ?>" name="title" value="" placeholder="" class="form-control" required aria-required="true">
	</div>
</div>

<div class="col-sm-12 mb-2">
    <div class="row">
   
        <div class="col-6 col-md-4">
            <div class="form-group">
                <?php echo renderFormLabel('start', 'Date start:', '', false, true); ?>
                <div class="input-group">
                    <div class="input-group-prepend">
                      <span class="input-group-text"><i class="far fa-clock" aria-hidden="true"></i></span>
                    </div>
                    <input type="datetime-local" name="start" value="" class="form-control" id="start" aria-describedby="start_hint" required aria-required="true">
                </div><!-- /.input group -->
                <small id="start_hint" class="form-text text-muted">Select or enter start date and time (YYYY-MM-DD HH:mm).</small>
            </div>
        </div>
        
        <div class="col-6 col-md-4">
            <div class="form-group">
                <?php echo renderFormLabel('end', 'Date end:', '', false, true); ?>
                <div class="input-group">
                    <div class="input-group-prepend">
                      <span class="input-group-text"><i class="far fa-clock" aria-hidden="true"></i></span>
                    </div>
                    <input type="datetime-local" name="end" value="" class="form-control" id="end" aria-describedby="end_hint" required aria-required="true">
                </div><!-- /.input group -->
                <small id="end_hint" class="form-text text-muted">Select or enter end date and time (YYYY-MM-DD HH:mm).</small>
            </div>
        </div>

		<div class="col-6 col-md-3">
			<div class="form-group">
				<?php $fieldId = formScopedId('event', 'timezone'); ?>
				<?php echo renderFormLabel($fieldId, 'Time zone', '', false, true); ?>
				<select id="<?php echo $fieldId; ?>" name="timezone" class="form-control" required aria-required="true">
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

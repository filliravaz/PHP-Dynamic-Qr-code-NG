<!-- Input forms -->
<div class="col-sm-4">
	<div class="form-group">
		<?php $fieldId = formScopedId('event', 'title'); ?>
		<?php echo renderFormLabel($fieldId, 'Title:', '', false, true); ?>
		<input type="text" id="<?php echo $fieldId; ?>" name="title" value="<?php echo htmlspecialchars(oldInputValue('title'), ENT_QUOTES, 'UTF-8'); ?>" placeholder="" class="form-control<?php echo hasActiveFieldError('title') ? ' is-invalid' : ''; ?>" required aria-required="true"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'title'); ?>>
		<?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'title'); ?>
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
                    <input type="datetime-local" name="start" value="<?php echo htmlspecialchars(oldInputValue('start'), ENT_QUOTES, 'UTF-8'); ?>" class="form-control<?php echo hasActiveFieldError('start') ? ' is-invalid' : ''; ?>" id="start" required aria-required="true"<?php echo renderFieldValidationAttrs('start', getActiveFieldErrors(), 'start', ['start_hint']); ?>>
                </div><!-- /.input group -->
                <small id="start_hint" class="form-text text-muted">Select or enter start date and time (YYYY-MM-DD HH:mm).</small>
                <?php echo renderFieldErrorFeedback('start', getActiveFieldErrors(), 'start'); ?>
            </div>
        </div>
        
        <div class="col-6 col-md-4">
            <div class="form-group">
                <?php echo renderFormLabel('end', 'Date end:', '', false, true); ?>
                <div class="input-group">
                    <div class="input-group-prepend">
                      <span class="input-group-text"><i class="far fa-clock" aria-hidden="true"></i></span>
                    </div>
                    <input type="datetime-local" name="end" value="<?php echo htmlspecialchars(oldInputValue('end'), ENT_QUOTES, 'UTF-8'); ?>" class="form-control<?php echo hasActiveFieldError('end') ? ' is-invalid' : ''; ?>" id="end" required aria-required="true"<?php echo renderFieldValidationAttrs('end', getActiveFieldErrors(), 'end', ['end_hint']); ?>>
                </div><!-- /.input group -->
                <small id="end_hint" class="form-text text-muted">Select or enter end date and time (YYYY-MM-DD HH:mm).</small>
                <?php echo renderFieldErrorFeedback('end', getActiveFieldErrors(), 'end'); ?>
            </div>
        </div>

		<div class="col-6 col-md-3">
			<div class="form-group">
				<?php $fieldId = formScopedId('event', 'timezone'); $selectedTimezone = oldInputValue('timezone'); ?>
				<?php echo renderFormLabel($fieldId, 'Time zone', '', false, true); ?>
				<select id="<?php echo $fieldId; ?>" name="timezone" class="form-control<?php echo hasActiveFieldError('timezone') ? ' is-invalid' : ''; ?>" required aria-required="true"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'timezone'); ?>>
				<?php
				ob_start();
				include BASE_PATH . '/forms/static/timezones.html';
				$timezoneOptionsHtml = ob_get_clean();
				if ($selectedTimezone !== '') {
					$timezoneOptionsHtml = preg_replace('/\sselected(?:="selected")?/i', '', $timezoneOptionsHtml);
					$escapedTimezone = preg_quote(htmlspecialchars($selectedTimezone, ENT_QUOTES, 'UTF-8'), '/');
					$timezoneOptionsHtml = preg_replace(
						'/(<option\b[^>]*\bvalue="' . $escapedTimezone . '")/i',
						'$1 selected',
						$timezoneOptionsHtml,
						1
					);
				}
				echo $timezoneOptionsHtml;
				?> 
				</select>
				<?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'timezone'); ?>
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
                <input type="text" id="<?php echo $fieldId; ?>" name="location" value="<?php echo htmlspecialchars(oldInputValue('location'), ENT_QUOTES, 'UTF-8'); ?>" placeholder="" class="form-control<?php echo hasActiveFieldError('location') ? ' is-invalid' : ''; ?>"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'location'); ?>>
                <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'location'); ?>
            </div>
        </div>
    
        <div class="col-6 col-md-5">
            <div class="form-group">
                <?php $fieldId = formScopedId('event', 'description'); ?>
                <?php echo renderFormLabel($fieldId, 'Event description'); ?>
                <input type="text" id="<?php echo $fieldId; ?>" name="description" value="<?php echo htmlspecialchars(oldInputValue('description'), ENT_QUOTES, 'UTF-8'); ?>" placeholder="" class="form-control<?php echo hasActiveFieldError('description') ? ' is-invalid' : ''; ?>"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'description'); ?>>
                <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'description'); ?>
            </div>
        </div>
        
        <div class="col-6 col-md-3">
            <div class="form-group">
                <?php $fieldId = formScopedId('event', 'url'); ?>
                <?php echo renderFormLabel($fieldId, 'URL:'); ?>
                <input type="url" id="<?php echo $fieldId; ?>" name="url" value="<?php echo htmlspecialchars(oldInputValue('url'), ENT_QUOTES, 'UTF-8'); ?>" placeholder="" class="form-control<?php echo hasActiveFieldError('url') ? ' is-invalid' : ''; ?>"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'url'); ?>>
                <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'url'); ?>
            </div>
        </div>
    </div>
</div>

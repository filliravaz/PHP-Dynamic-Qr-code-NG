    <!-- Input forms -->
    <div class="col-sm-12 mb-2">
        <div class="row">
            <div class="col-12 col-md-3">
                <div class="form-group">
                    <?php $selectedMeetingPlatform = oldInputValue('platform', 'zoom'); ?>
                    <?php echo renderFormLabel('meeting-platform-select', 'Platform', '', false, true); ?>
                    <select name="platform" class="form-control<?php echo hasActiveFieldError('platform') ? ' is-invalid' : ''; ?>" id="meeting-platform-select" required aria-required="true"<?php echo renderFieldValidationAttrs('meeting-platform-select', getActiveFieldErrors(), 'platform'); ?>>
                        <option value="zoom"<?php echo $selectedMeetingPlatform === 'zoom' ? ' selected' : ''; ?>>Zoom</option>
                        <option value="teams"<?php echo $selectedMeetingPlatform === 'teams' ? ' selected' : ''; ?>>Microsoft Teams</option>
                        <option value="facetime"<?php echo $selectedMeetingPlatform === 'facetime' ? ' selected' : ''; ?>>FaceTime</option>
                    </select>
                    <?php echo renderFieldErrorFeedback('meeting-platform-select', getActiveFieldErrors(), 'platform'); ?>
                </div>
            </div>
            <div class="col-12 col-md-4">
                <div class="form-group">
                    <?php $fieldId = formScopedId('meeting', 'meeting_id'); ?>
                    <?php echo renderFormLabel($fieldId, 'Meeting ID / Apple ID / Phone'); ?>
                    <input type="text" id="<?php echo $fieldId; ?>" name="meeting_id" value="<?php echo htmlspecialchars(oldInputValue('meeting_id'), ENT_QUOTES, 'UTF-8'); ?>" class="form-control<?php echo hasActiveFieldError('meeting_id') ? ' is-invalid' : ''; ?>" placeholder="123 456 7890 or user@apple.com"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'meeting_id'); ?>>
                    <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'meeting_id'); ?>
                </div>
            </div>
            <div class="col-12 col-md-3">
                <div class="form-group">
                    <?php $fieldId = formScopedId('meeting', 'password'); ?>
                    <?php echo renderFormLabel($fieldId, 'Passcode (Zoom, Optional)'); ?>
                    <input type="text" id="<?php echo $fieldId; ?>" name="password" value="" class="form-control<?php echo hasActiveFieldError('password') ? ' is-invalid' : ''; ?>" placeholder="123456"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'password'); ?>>
                    <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'password'); ?>
                </div>
            </div>
            <div class="col-12 col-md-8">
                <div class="form-group">
                    <?php $fieldId = formScopedId('meeting', 'url'); ?>
                    <?php echo renderFormLabel($fieldId, 'Or Full Meeting Invitation URL (Teams / Custom)'); ?>
                    <input type="url" id="<?php echo $fieldId; ?>" name="url" value="<?php echo htmlspecialchars(oldInputValue('url'), ENT_QUOTES, 'UTF-8'); ?>" class="form-control<?php echo hasActiveFieldError('url') ? ' is-invalid' : ''; ?>" placeholder="https://teams.microsoft.com/l/meetup-join/..."<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'url'); ?>>
                    <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'url'); ?>
                </div>
            </div>
        </div>
    </div>

<?php echo renderStaticQrFormOpen('meeting'); ?>
    <?php include BASE_PATH.'/forms/qrcode_options.php'; ?>
    <!-- Input forms -->
    <div class="col-sm-12 mb-2">
        <div class="row">
            <div class="col-12 col-md-3">
                <div class="form-group">
                    <?php echo renderFormLabel('meeting-platform-select', 'Platform *'); ?>
                    <select name="platform" class="form-control" id="meeting-platform-select">
                        <option value="zoom">Zoom</option>
                        <option value="teams">Microsoft Teams</option>
                        <option value="facetime">FaceTime</option>
                    </select>
                </div>
            </div>
            <div class="col-12 col-md-4">
                <div class="form-group">
                    <?php $fieldId = formScopedId('meeting', 'meeting_id'); ?>
                    <?php echo renderFormLabel($fieldId, 'Meeting ID / Apple ID / Phone'); ?>
                    <input type="text" id="<?php echo $fieldId; ?>" name="meeting_id" class="form-control" placeholder="123 456 7890 or user@apple.com">
                </div>
            </div>
            <div class="col-12 col-md-3">
                <div class="form-group">
                    <?php $fieldId = formScopedId('meeting', 'password'); ?>
                    <?php echo renderFormLabel($fieldId, 'Passcode (Zoom, Optional)'); ?>
                    <input type="text" id="<?php echo $fieldId; ?>" name="password" class="form-control" placeholder="123456">
                </div>
            </div>
            <div class="col-12 col-md-8">
                <div class="form-group">
                    <?php $fieldId = formScopedId('meeting', 'url'); ?>
                    <?php echo renderFormLabel($fieldId, 'Or Full Meeting Invitation URL (Teams / Custom)'); ?>
                    <input type="url" id="<?php echo $fieldId; ?>" name="url" class="form-control" placeholder="https://teams.microsoft.com/l/meetup-join/...">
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

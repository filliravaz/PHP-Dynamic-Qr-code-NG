<?php echo renderStaticQrFormOpen('social'); ?>
    <?php include BASE_PATH.'/forms/qrcode_options.php'; ?>
    <!-- Input forms -->
    <div class="col-sm-12 mb-2">
        <div class="row">
            <div class="col-12 col-md-3">
                <div class="form-group">
                    <?php echo renderFormLabel('social-platform-select', 'Platform *'); ?>
                    <select name="platform" class="form-control" id="social-platform-select">
                        <option value="youtube">YouTube</option>
                        <option value="instagram">Instagram</option>
                        <option value="twitter">X / Twitter</option>
                        <option value="linkedin">LinkedIn</option>
                        <option value="tiktok">TikTok</option>
                    </select>
                </div>
            </div>
            <div class="col-12 col-md-4">
                <div class="form-group">
                    <?php $fieldId = formScopedId('social', 'username'); ?>
                    <?php echo renderFormLabel($fieldId, 'Handle / Username *'); ?>
                    <div class="input-group">
                        <div class="input-group-prepend">
                            <span class="input-group-text">@</span>
                        </div>
                        <input type="text" id="<?php echo $fieldId; ?>" name="username" class="form-control" placeholder="username" pattern="^@?[A-Za-z0-9_.\-]+$" title="Letters, numbers, underscores, dashes, and periods only">
                    </div>
                </div>
            </div>
            <div class="col-12 col-md-5">
                <div class="form-group">
                    <?php $fieldId = formScopedId('social', 'custom_url'); ?>
                    <?php echo renderFormLabel($fieldId, 'Or Full Profile URL (Optional)'); ?>
                    <input type="url" id="<?php echo $fieldId; ?>" name="custom_url" class="form-control" placeholder="https://instagram.com/myprofile">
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

    <!-- Input forms -->
    <div class="col-sm-12 mb-2">
        <div class="row">
            <div class="col-12 col-md-3">
                <div class="form-group">
                    <?php echo renderFormLabel('social-platform-select', 'Platform', '', false, true); ?>
                    <select name="platform" class="form-control" id="social-platform-select" required aria-required="true">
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
                    <?php echo renderFormInput('social', 'username', 'Handle / Username', [
                        'type' => 'text',
                        'placeholder' => 'username',
                        'pattern' => '^@?[A-Za-z0-9_.\-]+$',
                        'title' => 'Letters, numbers, underscores, dashes, and periods only',
                        'prepend' => '@',
                        'autocomplete' => 'section-social username',
                        'required' => true,
                    ]); ?>
                </div>
            </div>
            <div class="col-12 col-md-5">
                <div class="form-group">
                    <?php echo renderFormInput('social', 'custom_url', 'Or Full Profile URL (Optional)', [
                        'type' => 'url',
                        'placeholder' => 'https://instagram.com/myprofile',
                        'autocomplete' => 'url',
                    ]); ?>
                </div>
            </div>
        </div>
    </div>

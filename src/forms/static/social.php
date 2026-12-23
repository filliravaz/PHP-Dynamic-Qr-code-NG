    <!-- Input forms -->
    <div class="col-sm-12 mb-2">
        <div class="row">
            <div class="col-12 col-md-3">
                <div class="form-group">
                    <?php $selectedSocialPlatform = oldInputValue('platform', 'youtube'); ?>
                    <?php echo renderFormLabel('social-platform-select', 'Platform', '', false, true); ?>
                    <select name="platform" class="form-control<?php echo hasActiveFieldError('platform') ? ' is-invalid' : ''; ?>" id="social-platform-select" required aria-required="true"<?php echo renderFieldValidationAttrs('social-platform-select', getActiveFieldErrors(), 'platform'); ?>>
                        <option value="youtube"<?php echo $selectedSocialPlatform === 'youtube' ? ' selected' : ''; ?>>YouTube</option>
                        <option value="instagram"<?php echo $selectedSocialPlatform === 'instagram' ? ' selected' : ''; ?>>Instagram</option>
                        <option value="twitter"<?php echo $selectedSocialPlatform === 'twitter' ? ' selected' : ''; ?>>X / Twitter</option>
                        <option value="linkedin"<?php echo $selectedSocialPlatform === 'linkedin' ? ' selected' : ''; ?>>LinkedIn</option>
                        <option value="tiktok"<?php echo $selectedSocialPlatform === 'tiktok' ? ' selected' : ''; ?>>TikTok</option>
                    </select>
                    <?php echo renderFieldErrorFeedback('social-platform-select', getActiveFieldErrors(), 'platform'); ?>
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

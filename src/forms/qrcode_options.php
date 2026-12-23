<?php
if (!function_exists('formUniqueUid')) {
    require_once BASE_PATH . '/helpers/helpers.php';
}
$optUid = formUniqueUid('opt');
$showOptionsFooter = $qrOptionsShowFooter ?? true;
$requireColorInputs = $qrOptionsRequireColors ?? false;
$colorRequiredAttr = $requireColorInputs ? ' required="required"' : '';
$colorRequiredStar = $requireColorInputs ? ' *' : '';

$optFieldErrors = getActiveFieldErrors();
$optRecovery = activeFormRecovery();

$fgVal = oldInputValue('foreground', '#000000');
$fgPickerVal = preg_match('/^#[0-9a-fA-F]{6}$/', $fgVal) ? $fgVal : '#000000';
$bgVal = oldInputValue('background', '#ffffff');
$bgPickerVal = preg_match('/^#[0-9a-fA-F]{6}$/', $bgVal) ? $bgVal : '#ffffff';
$levelVal = oldInputValue('level', 'M');
$sizeVal = oldInputValue('size', '300');

$gradientTypeVal = oldInputValue('gradient_type', 'none');
$showGradientFields = in_array($gradientTypeVal, ['linear', 'radial'], true);
$showGradientRotation = ($gradientTypeVal === 'linear');
$gradientColorVal = oldInputValue('gradient_color', '#007bff');
$gradientColorPickerVal = preg_match('/^#[0-9a-fA-F]{6}$/', $gradientColorVal) ? $gradientColorVal : '#007bff';
$gradientAngleVal = oldInputValue('gradient_angle', '45');
if (!is_numeric($gradientAngleVal)) {
    $gradientAngleVal = '45';
}
$gradientAngleInt = max(0, min(360, (int)$gradientAngleVal));
$gradientBalanceVal = oldInputValue('gradient_balance', '50');
if (!is_numeric($gradientBalanceVal)) {
    $gradientBalanceVal = '50';
}
$gradientBalanceInt = max(10, min(90, (int)$gradientBalanceVal));

$customEyesEnabled = oldInputValue('custom_eyes_enabled', '') !== '';
$eyeOuterVal = oldInputValue('eye_outer', '#000000');
$eyeOuterPickerVal = preg_match('/^#[0-9a-fA-F]{6}$/', $eyeOuterVal) ? $eyeOuterVal : '#000000';
$eyeInnerVal = oldInputValue('eye_inner', '#000000');
$eyeInnerPickerVal = preg_match('/^#[0-9a-fA-F]{6}$/', $eyeInnerVal) ? $eyeInnerVal : '#000000';

$roundBlockVal = oldInputValue('round_block', 'margin');
$logoShapeVal = oldInputValue('logo_shape', 'circle');
$logoScaleVal = oldInputValue('logo_scale', '20');
if (!is_numeric($logoScaleVal)) {
    $logoScaleVal = '20';
}
$logoScaleInt = max(15, min(35, (int)$logoScaleVal));

$logoErrorId = 'logo_file_error_' . $optUid;
$logoFileError = $optFieldErrors['logo_file'] ?? '';
if ($logoFileError === '' && !empty($optRecovery['logo_reattach_notice'])) {
    $logoFileError = getFormLogoReattachNoticeText();
}
$logoHasError = ($logoFileError !== '');

$filenameVal = oldInputValue('filename', '');
$filenameError = $optFieldErrors['filename'] ?? '';
$formatVal = oldInputValue('format', 'png');
$formatError = $optFieldErrors['format'] ?? '';
$ownerVal = oldInputValue('id_owner', '');
?>
<div class="col-sm-12 mb-3">
    <div class="row">
        <div class="col-6 col-md-3">
            <label for="fg_<?php echo $optUid; ?>">Foreground Color<?php echo $colorRequiredStar; ?></label>
            <div class="input-group my-colorpicker2">
                <div class="input-group-prepend">
                    <span class="input-group-text p-1">
                        <input type="color" id="fg_picker_<?php echo $optUid; ?>" class="qr-color-swatch" value="<?php echo htmlspecialchars($fgPickerVal, ENT_QUOTES, 'UTF-8'); ?>" aria-label="Foreground color picker">
                    </span>
                </div>
                <input type="text" id="fg_<?php echo $optUid; ?>" class="form-control input-foreground" name="foreground" value="<?php echo htmlspecialchars($fgVal, ENT_QUOTES, 'UTF-8'); ?>" aria-describedby="fg_hint_<?php echo $optUid; ?>"<?php echo $colorRequiredAttr; ?>>
            </div>
            <small id="fg_hint_<?php echo $optUid; ?>" class="form-text text-muted">Hex format: #RRGGBB (e.g. #000000)</small>
        </div>

        <div class="col-6 col-md-3">
            <label for="bg_<?php echo $optUid; ?>">Background Color<?php echo $colorRequiredStar; ?></label>
            <div class="input-group my-colorpicker2">
                <div class="input-group-prepend">
                    <span class="input-group-text p-1">
                        <input type="color" id="bg_picker_<?php echo $optUid; ?>" class="qr-color-swatch" value="<?php echo htmlspecialchars($bgPickerVal, ENT_QUOTES, 'UTF-8'); ?>" aria-label="Background color picker">
                    </span>
                </div>
                <input type="text" id="bg_<?php echo $optUid; ?>" class="form-control input-background" name="background" value="<?php echo htmlspecialchars($bgVal, ENT_QUOTES, 'UTF-8'); ?>" aria-describedby="bg_hint_<?php echo $optUid; ?>"<?php echo $colorRequiredAttr; ?>>
            </div>
            <small id="bg_hint_<?php echo $optUid; ?>" class="form-text text-muted">Hex format: #RRGGBB (e.g. #ffffff)</small>
        </div>

        <div class="col-6 col-md-3">
            <label for="level_<?php echo $optUid; ?>">Precision / ECC</label>
            <select name="level" id="level_<?php echo $optUid; ?>" class="form-control select-level">
                <option value="L"<?php echo $levelVal === 'L' ? ' selected' : ''; ?>>L - Low (7% recovery)</option>
                <option value="M"<?php echo $levelVal === 'M' ? ' selected' : ''; ?>>M - Medium (15% recovery)</option>
                <option value="Q"<?php echo $levelVal === 'Q' ? ' selected' : ''; ?>>Q - High (25% recovery)</option>
                <option value="H"<?php echo $levelVal === 'H' ? ' selected' : ''; ?>>H - Best (30% recovery)</option>
            </select>
        </div>

        <div class="col-6 col-md-3">
            <label for="size_<?php echo $optUid; ?>">Size (px)</label>
            <select name="size" id="size_<?php echo $optUid; ?>" class="form-control select-size">
                <?php foreach (['150', '200', '300', '400', '500', '600', '800', '1000'] as $sz): ?>
                <option value="<?php echo $sz; ?>"<?php echo (string)$sizeVal === $sz ? ' selected' : ''; ?>><?php echo $sz; ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>
</div>

<!-- Color Styling & Gradient Section -->
<div class="col-sm-12 mb-3">
    <div class="card card-secondary card-outline">
        <div class="card-header py-2">
            <h3 class="card-title text-sm"><i class="fas fa-fill-drip mr-1"></i> Color Styling, Gradients & Eye Markers</h3>
            <div class="card-tools">
                <button type="button" class="btn btn-tool" data-card-widget="collapse" aria-label="Collapse Color Styling, Gradients &amp; Eye Markers card" aria-expanded="true"><i class="fas fa-minus" aria-hidden="true"></i></button>
            </div>
        </div>
        <div class="card-body py-3">
            <div class="row">
                <div class="col-12 col-md-3 mb-2">
                    <label class="text-sm" for="gradient_type_<?php echo $optUid; ?>">Color Mode</label>
                    <select name="gradient_type" id="gradient_type_<?php echo $optUid; ?>" class="form-control select-gradient-type">
                        <option value="none"<?php echo $gradientTypeVal === 'none' ? ' selected' : ''; ?>>Solid Single Color</option>
                        <option value="linear"<?php echo $gradientTypeVal === 'linear' ? ' selected' : ''; ?>>Linear Gradient (Dual Color)</option>
                        <option value="radial"<?php echo $gradientTypeVal === 'radial' ? ' selected' : ''; ?>>Radial Gradient (Center Outward)</option>
                    </select>
                </div>
                <div class="col-12 col-md-3 mb-2 gradient-color-group"<?php echo $showGradientFields ? '' : ' style="display: none;"'; ?>>
                    <label class="text-sm" for="gradient_color_<?php echo $optUid; ?>">Gradient Secondary Color</label>
                    <div class="input-group my-colorpicker2">
                        <div class="input-group-prepend">
                            <span class="input-group-text p-1">
                                <input type="color" id="gradient_color_picker_<?php echo $optUid; ?>" class="qr-color-swatch" value="<?php echo htmlspecialchars($gradientColorPickerVal, ENT_QUOTES, 'UTF-8'); ?>" aria-label="Gradient secondary color picker">
                            </span>
                        </div>
                        <input type="text" id="gradient_color_<?php echo $optUid; ?>" class="form-control input-gradient-color" name="gradient_color" value="<?php echo htmlspecialchars($gradientColorVal, ENT_QUOTES, 'UTF-8'); ?>" aria-describedby="gradient_color_hint_<?php echo $optUid; ?>">
                    </div>
                    <small id="gradient_color_hint_<?php echo $optUid; ?>" class="form-text text-muted">Hex format: #RRGGBB (e.g. #007bff)</small>
                </div>
                <div class="col-12 col-md-3 mb-2 gradient-rotation-group"<?php echo $showGradientRotation ? '' : ' style="display: none;"'; ?>>
                    <div class="d-flex justify-content-between">
                        <label class="text-sm" for="gradient_angle_<?php echo $optUid; ?>">Rotation Angle</label>
                        <span class="badge badge-info gradient-angle-val text-xs align-self-center"><?php echo $gradientAngleInt; ?>°</span>
                    </div>
                    <input type="range" id="gradient_angle_<?php echo $optUid; ?>" class="custom-range input-gradient-angle" name="gradient_angle" min="0" max="360" step="5" value="<?php echo $gradientAngleInt; ?>" aria-valuetext="<?php echo $gradientAngleInt; ?> degrees">
                    <div class="btn-group btn-group-toggle w-100 mt-1" role="group" aria-label="Quick rotation angles">
                        <?php foreach ([0, 45, 90, 135, 180] as $quickAngle): ?>
                        <?php $isActiveAngle = ($gradientAngleInt === $quickAngle); ?>
                        <button type="button" class="btn btn-xs btn-outline-secondary btn-quick-angle<?php echo $isActiveAngle ? ' active' : ''; ?>" data-angle="<?php echo $quickAngle; ?>" aria-pressed="<?php echo $isActiveAngle ? 'true' : 'false'; ?>"><?php echo $quickAngle; ?>°</button>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="col-12 col-md-3 mb-2 gradient-balance-group"<?php echo $showGradientFields ? '' : ' style="display: none;"'; ?>>
                    <div class="d-flex justify-content-between">
                        <label class="text-sm" for="gradient_balance_<?php echo $optUid; ?>">Gradient Balance</label>
                        <span class="badge badge-secondary gradient-balance-val text-xs align-self-center"><?php echo $gradientBalanceInt; ?>%</span>
                    </div>
                    <input type="range" id="gradient_balance_<?php echo $optUid; ?>" class="custom-range input-gradient-balance" name="gradient_balance" min="10" max="90" step="1" value="<?php echo $gradientBalanceInt; ?>" aria-valuetext="<?php echo $gradientBalanceInt; ?> percent">
                    <div class="d-flex justify-content-between text-muted" style="font-size: 10px;">
                        <span>Color 1</span>
                        <span>Equal (50%)</span>
                        <span>Color 2</span>
                    </div>
                </div>
            </div>

            <div class="border-top pt-2 mt-2">
                <div class="custom-control custom-checkbox mb-2">
                    <input type="checkbox" class="custom-control-input toggle-custom-eyes" id="toggle_eyes_<?php echo $optUid; ?>" name="custom_eyes_enabled" value="1"<?php echo $customEyesEnabled ? ' checked' : ''; ?>>
                    <label class="custom-control-label text-sm font-weight-normal toggle-custom-eyes-label" for="toggle_eyes_<?php echo $optUid; ?>" style="cursor: pointer;">
                        Customize Eye / Corner Marker Colors independently
                    </label>
                </div>
                <div class="row custom-eyes-group"<?php echo $customEyesEnabled ? '' : ' style="display: none;"'; ?>>
                    <div class="col-12 col-md-6 mb-2">
                        <label class="text-sm" for="eye_outer_<?php echo $optUid; ?>">Outer Eye / Corner Frame Color</label>
                        <div class="input-group my-colorpicker2">
                            <div class="input-group-prepend">
                                <span class="input-group-text p-1">
                                    <input type="color" id="eye_outer_picker_<?php echo $optUid; ?>" class="qr-color-swatch" value="<?php echo htmlspecialchars($eyeOuterPickerVal, ENT_QUOTES, 'UTF-8'); ?>" aria-label="Outer eye color picker">
                                </span>
                            </div>
                            <input type="text" id="eye_outer_<?php echo $optUid; ?>" class="form-control input-eye-outer" name="eye_outer" value="<?php echo htmlspecialchars($eyeOuterVal, ENT_QUOTES, 'UTF-8'); ?>" aria-describedby="eye_outer_hint_<?php echo $optUid; ?>">
                        </div>
                        <small id="eye_outer_hint_<?php echo $optUid; ?>" class="form-text text-muted">Hex format: #RRGGBB (e.g. #000000)</small>
                    </div>
                    <div class="col-12 col-md-6 mb-2">
                        <label class="text-sm" for="eye_inner_<?php echo $optUid; ?>">Inner Eye / Pupil Dot Color</label>
                        <div class="input-group my-colorpicker2">
                            <div class="input-group-prepend">
                                <span class="input-group-text p-1">
                                    <input type="color" id="eye_inner_picker_<?php echo $optUid; ?>" class="qr-color-swatch" value="<?php echo htmlspecialchars($eyeInnerPickerVal, ENT_QUOTES, 'UTF-8'); ?>" aria-label="Inner eye color picker">
                                </span>
                            </div>
                            <input type="text" id="eye_inner_<?php echo $optUid; ?>" class="form-control input-eye-inner" name="eye_inner" value="<?php echo htmlspecialchars($eyeInnerVal, ENT_QUOTES, 'UTF-8'); ?>" aria-describedby="eye_inner_hint_<?php echo $optUid; ?>">
                        </div>
                        <small id="eye_inner_hint_<?php echo $optUid; ?>" class="form-text text-muted">Hex format: #RRGGBB (e.g. #000000)</small>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="col-sm-12 mb-3">
    <div class="card card-secondary card-outline">
        <div class="card-header py-2">
            <h3 class="card-title text-sm"><i class="fas fa-palette mr-1"></i> Advanced Customization & Embedded Emblem / Logo</h3>
            <div class="card-tools">
                <button type="button" class="btn btn-tool" data-card-widget="collapse" aria-label="Collapse Advanced Customization &amp; Embedded Emblem / Logo card" aria-expanded="true"><i class="fas fa-minus" aria-hidden="true"></i></button>
            </div>
        </div>
        <div class="card-body py-3">
            <div class="row">
                <div class="col-12 col-md-3 mb-2">
                    <label class="text-sm" for="round_block_<?php echo $optUid; ?>">Block / Module Style</label>
                    <select name="round_block" id="round_block_<?php echo $optUid; ?>" class="form-control select-round-block">
                        <option value="margin"<?php echo $roundBlockVal === 'margin' ? ' selected' : ''; ?>>Square (Standard)</option>
                        <option value="shrink"<?php echo $roundBlockVal === 'shrink' ? ' selected' : ''; ?>>Dots / Circles</option>
                        <option value="rounded"<?php echo $roundBlockVal === 'rounded' ? ' selected' : ''; ?>>Rounded Modules</option>
                    </select>
                </div>
                <div class="col-12 col-md-3 mb-2">
                    <label class="text-sm" for="logo_shape_<?php echo $optUid; ?>">Emblem Shape</label>
                    <select name="logo_shape" id="logo_shape_<?php echo $optUid; ?>" class="form-control select-logo-shape">
                        <option value="circle"<?php echo $logoShapeVal === 'circle' ? ' selected' : ''; ?>>Circle / Round</option>
                        <option value="rounded"<?php echo $logoShapeVal === 'rounded' ? ' selected' : ''; ?>>Rounded Square</option>
                        <option value="square"<?php echo $logoShapeVal === 'square' ? ' selected' : ''; ?>>Square</option>
                        <option value="none"<?php echo $logoShapeVal === 'none' ? ' selected' : ''; ?>>None (Transparent)</option>
                    </select>
                </div>
                <div class="col-12 col-md-3 mb-2">
                    <label class="text-sm" for="logo_file_<?php echo $optUid; ?>">Custom Logo Upload</label>
                    <div class="custom-file">
                        <input type="hidden" name="MAX_FILE_SIZE" value="5242880">
                        <input type="file" id="logo_file_<?php echo $optUid; ?>" class="custom-file-input input-logo-file<?php echo $logoHasError ? ' is-invalid' : ''; ?>" name="logo_file" accept="image/png,image/jpeg,image/webp" data-error-target="<?php echo htmlspecialchars($logoErrorId, ENT_QUOTES, 'UTF-8'); ?>" aria-describedby="logo_file_hint_<?php echo $optUid; ?><?php echo $logoHasError ? ' ' . htmlspecialchars($logoErrorId, ENT_QUOTES, 'UTF-8') : ''; ?>"<?php echo $logoHasError ? ' aria-invalid="true"' : ''; ?>>
                        <span class="custom-file-label text-truncate" aria-hidden="true">Choose image...</span>
                    </div>
                    <small id="logo_file_hint_<?php echo $optUid; ?>" class="form-text text-muted">PNG, JPG or WebP (max 5MB)</small>
                    <div id="<?php echo htmlspecialchars($logoErrorId, ENT_QUOTES, 'UTF-8'); ?>" class="invalid-feedback d-block logo-file-error" role="alert" aria-live="polite"><?php echo htmlspecialchars($logoFileError, ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
                <div class="col-12 col-md-3 mb-2">
                    <label class="text-sm" for="logo_scale_<?php echo $optUid; ?>">Logo Scale: <strong class="logo-scale-value"><?php echo $logoScaleInt; ?>%</strong></label>
                    <input type="range" id="logo_scale_<?php echo $optUid; ?>" class="custom-range input-logo-scale" name="logo_scale" min="15" max="35" value="<?php echo $logoScaleInt; ?>" step="1" aria-valuetext="<?php echo $logoScaleInt; ?> percent">
                    <small class="text-muted">Auto-elevates ECC to High for scanability</small>
                </div>
            </div>

            <?php include BASE_PATH . '/includes/preset_emblem_selector.php'; ?>
        </div>
    </div>
</div>

<?php if ($showOptionsFooter): ?>
<div class="col-sm-12 mb-2">
    <div class="row">
        <div class="col-sm-6">
            <div class="form-group">
                <label for="filename_<?php echo $optUid; ?>">Filename *</label>
                <input type="text" id="filename_<?php echo $optUid; ?>" name="filename" value="<?php echo htmlspecialchars($filenameVal, ENT_QUOTES, 'UTF-8'); ?>" placeholder="My QR Code" class="form-control input-filename<?php echo $filenameError !== '' ? ' is-invalid' : ''; ?>" required="required"<?php echo renderFieldValidationAttrs('filename_' . $optUid, getActiveFieldErrors(), 'filename'); ?>>
                <?php echo renderFieldErrorFeedback('filename_' . $optUid, getActiveFieldErrors(), 'filename'); ?>
            </div>
        </div>

        <div class="col-sm-3 col-6">
            <div class="form-group">
                <label for="format_<?php echo $optUid; ?>">Format *</label>
                <select name="format" id="format_<?php echo $optUid; ?>" class="form-control select-format<?php echo $formatError !== '' ? ' is-invalid' : ''; ?>" required="required"<?php echo renderFieldValidationAttrs('format_' . $optUid, getActiveFieldErrors(), 'format'); ?>>
                    <option value="png"<?php echo $formatVal === 'png' ? ' selected' : ''; ?>>PNG</option>
                    <option value="svg"<?php echo $formatVal === 'svg' ? ' selected' : ''; ?>>SVG</option>
                    <option value="webp"<?php echo $formatVal === 'webp' ? ' selected' : ''; ?>>WebP</option>
                    <option value="jpeg"<?php echo $formatVal === 'jpeg' ? ' selected' : ''; ?>>JPEG</option>
                </select>
                <?php echo renderFieldErrorFeedback('format_' . $optUid, getActiveFieldErrors(), 'format'); ?>
            </div>
        </div>

        <?php
        // PERF-02: Reuse pre-queried user list to prevent 22 duplicate SQL queries across tabs
        if (isset($_SESSION['type']) && $_SESSION['type'] === 'super' && !isset($allUsers)) {
            require_once BASE_PATH . '/lib/Users/Users.php';
            $users_instance = new Users();
            $allUsers = $users_instance->getAllUsers();
        }
        echo renderOwnerSelect([
            'id' => 'id_owner_' . $optUid,
            'selected' => $ownerVal,
            'empty_label' => 'All',
            'users' => $allUsers ?? null,
            'col_class' => 'col-sm-3 col-6',
            'preserve_unavailable' => false,
        ]);
        ?>
    </div>
</div>
<?php endif; ?>

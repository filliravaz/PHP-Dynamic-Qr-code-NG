<?php
if (!function_exists('formUniqueUid')) {
    require_once BASE_PATH . '/helpers/helpers.php';
}
$optUid = formUniqueUid('opt');
$showOptionsFooter = $qrOptionsShowFooter ?? true;
$requireColorInputs = $qrOptionsRequireColors ?? false;
$colorRequiredAttr = $requireColorInputs ? ' required="required"' : '';
$colorRequiredStar = $requireColorInputs ? ' *' : '';
?>
<div class="col-sm-12 mb-3">
    <div class="row">
        <div class="col-6 col-md-3">
            <label for="fg_<?php echo $optUid; ?>">Foreground Color<?php echo $colorRequiredStar; ?></label>
            <div class="input-group my-colorpicker2">
                <div class="input-group-prepend">
                    <span class="input-group-text p-1">
                        <input type="color" id="fg_picker_<?php echo $optUid; ?>" class="qr-color-swatch" value="#000000" aria-label="Foreground color picker">
                    </span>
                </div>
                <input type="text" id="fg_<?php echo $optUid; ?>" class="form-control input-foreground" name="foreground" value="#000000" aria-describedby="fg_hint_<?php echo $optUid; ?>"<?php echo $colorRequiredAttr; ?>>
            </div>
            <small id="fg_hint_<?php echo $optUid; ?>" class="form-text text-muted">Hex format: #RRGGBB (e.g. #000000)</small>
        </div>

        <div class="col-6 col-md-3">
            <label for="bg_<?php echo $optUid; ?>">Background Color<?php echo $colorRequiredStar; ?></label>
            <div class="input-group my-colorpicker2">
                <div class="input-group-prepend">
                    <span class="input-group-text p-1">
                        <input type="color" id="bg_picker_<?php echo $optUid; ?>" class="qr-color-swatch" value="#ffffff" aria-label="Background color picker">
                    </span>
                </div>
                <input type="text" id="bg_<?php echo $optUid; ?>" class="form-control input-background" name="background" value="#ffffff" aria-describedby="bg_hint_<?php echo $optUid; ?>"<?php echo $colorRequiredAttr; ?>>
            </div>
            <small id="bg_hint_<?php echo $optUid; ?>" class="form-text text-muted">Hex format: #RRGGBB (e.g. #ffffff)</small>
        </div>

        <div class="col-6 col-md-3">
            <label for="level_<?php echo $optUid; ?>">Precision / ECC</label>
            <select name="level" id="level_<?php echo $optUid; ?>" class="form-control select-level">
                <option value="L">L - Low (7% recovery)</option>
                <option value="M" selected>M - Medium (15% recovery)</option>
                <option value="Q">Q - High (25% recovery)</option>
                <option value="H">H - Best (30% recovery)</option>
            </select>
        </div>

        <div class="col-6 col-md-3">
            <label for="size_<?php echo $optUid; ?>">Size (px)</label>
            <select name="size" id="size_<?php echo $optUid; ?>" class="form-control select-size">
                <option value="150">150</option>
                <option value="200">200</option>
                <option value="300" selected>300</option>
                <option value="400">400</option>
                <option value="500">500</option>
                <option value="600">600</option>
                <option value="800">800</option>
                <option value="1000">1000</option>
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
                        <option value="none" selected>Solid Single Color</option>
                        <option value="linear">Linear Gradient (Dual Color)</option>
                        <option value="radial">Radial Gradient (Center Outward)</option>
                    </select>
                </div>
                <div class="col-12 col-md-3 mb-2 gradient-color-group" style="display: none;">
                    <label class="text-sm" for="gradient_color_<?php echo $optUid; ?>">Gradient Secondary Color</label>
                    <div class="input-group my-colorpicker2">
                        <div class="input-group-prepend">
                            <span class="input-group-text p-1">
                                <input type="color" id="gradient_color_picker_<?php echo $optUid; ?>" class="qr-color-swatch" value="#007bff" aria-label="Gradient secondary color picker">
                            </span>
                        </div>
                        <input type="text" id="gradient_color_<?php echo $optUid; ?>" class="form-control input-gradient-color" name="gradient_color" value="#007bff" aria-describedby="gradient_color_hint_<?php echo $optUid; ?>">
                    </div>
                    <small id="gradient_color_hint_<?php echo $optUid; ?>" class="form-text text-muted">Hex format: #RRGGBB (e.g. #007bff)</small>
                </div>
                <div class="col-12 col-md-3 mb-2 gradient-rotation-group" style="display: none;">
                    <div class="d-flex justify-content-between">
                        <label class="text-sm" for="gradient_angle_<?php echo $optUid; ?>">Rotation Angle</label>
                        <span class="badge badge-info gradient-angle-val text-xs align-self-center">45°</span>
                    </div>
                    <input type="range" id="gradient_angle_<?php echo $optUid; ?>" class="custom-range input-gradient-angle" name="gradient_angle" min="0" max="360" step="5" value="45" aria-valuetext="45 degrees">
                    <div class="btn-group btn-group-toggle w-100 mt-1" role="group" aria-label="Quick rotation angles">
                        <button type="button" class="btn btn-xs btn-outline-secondary btn-quick-angle" data-angle="0" aria-pressed="false">0°</button>
                        <button type="button" class="btn btn-xs btn-outline-secondary btn-quick-angle active" data-angle="45" aria-pressed="true">45°</button>
                        <button type="button" class="btn btn-xs btn-outline-secondary btn-quick-angle" data-angle="90" aria-pressed="false">90°</button>
                        <button type="button" class="btn btn-xs btn-outline-secondary btn-quick-angle" data-angle="135" aria-pressed="false">135°</button>
                        <button type="button" class="btn btn-xs btn-outline-secondary btn-quick-angle" data-angle="180" aria-pressed="false">180°</button>
                    </div>
                </div>
                <div class="col-12 col-md-3 mb-2 gradient-balance-group" style="display: none;">
                    <div class="d-flex justify-content-between">
                        <label class="text-sm" for="gradient_balance_<?php echo $optUid; ?>">Gradient Balance</label>
                        <span class="badge badge-secondary gradient-balance-val text-xs align-self-center">50%</span>
                    </div>
                    <input type="range" id="gradient_balance_<?php echo $optUid; ?>" class="custom-range input-gradient-balance" name="gradient_balance" min="10" max="90" step="1" value="50" aria-valuetext="50 percent">
                    <div class="d-flex justify-content-between text-muted" style="font-size: 10px;">
                        <span>Color 1</span>
                        <span>Equal (50%)</span>
                        <span>Color 2</span>
                    </div>
                </div>
            </div>

            <div class="border-top pt-2 mt-2">
                <div class="custom-control custom-checkbox mb-2">
                    <input type="checkbox" class="custom-control-input toggle-custom-eyes" id="toggle_eyes_<?php echo $optUid; ?>" name="custom_eyes_enabled" value="1">
                    <label class="custom-control-label text-sm font-weight-normal toggle-custom-eyes-label" for="toggle_eyes_<?php echo $optUid; ?>" style="cursor: pointer;">
                        Customize Eye / Corner Marker Colors independently
                    </label>
                </div>
                <div class="row custom-eyes-group" style="display: none;">
                    <div class="col-12 col-md-6 mb-2">
                        <label class="text-sm" for="eye_outer_<?php echo $optUid; ?>">Outer Eye / Corner Frame Color</label>
                        <div class="input-group my-colorpicker2">
                            <div class="input-group-prepend">
                                <span class="input-group-text p-1">
                                    <input type="color" id="eye_outer_picker_<?php echo $optUid; ?>" class="qr-color-swatch" value="#000000" aria-label="Outer eye color picker">
                                </span>
                            </div>
                            <input type="text" id="eye_outer_<?php echo $optUid; ?>" class="form-control input-eye-outer" name="eye_outer" value="#000000" aria-describedby="eye_outer_hint_<?php echo $optUid; ?>">
                        </div>
                        <small id="eye_outer_hint_<?php echo $optUid; ?>" class="form-text text-muted">Hex format: #RRGGBB (e.g. #000000)</small>
                    </div>
                    <div class="col-12 col-md-6 mb-2">
                        <label class="text-sm" for="eye_inner_<?php echo $optUid; ?>">Inner Eye / Pupil Dot Color</label>
                        <div class="input-group my-colorpicker2">
                            <div class="input-group-prepend">
                                <span class="input-group-text p-1">
                                    <input type="color" id="eye_inner_picker_<?php echo $optUid; ?>" class="qr-color-swatch" value="#000000" aria-label="Inner eye color picker">
                                </span>
                            </div>
                            <input type="text" id="eye_inner_<?php echo $optUid; ?>" class="form-control input-eye-inner" name="eye_inner" value="#000000" aria-describedby="eye_inner_hint_<?php echo $optUid; ?>">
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
                        <option value="margin" selected>Square (Standard)</option>
                        <option value="shrink">Dots / Circles</option>
                        <option value="rounded">Rounded Modules</option>
                    </select>
                </div>
                <div class="col-12 col-md-3 mb-2">
                    <label class="text-sm" for="logo_shape_<?php echo $optUid; ?>">Emblem Shape</label>
                    <select name="logo_shape" id="logo_shape_<?php echo $optUid; ?>" class="form-control select-logo-shape">
                        <option value="circle" selected>Circle / Round</option>
                        <option value="rounded">Rounded Square</option>
                        <option value="square">Square</option>
                        <option value="none">None (Transparent)</option>
                    </select>
                </div>
                <div class="col-12 col-md-3 mb-2">
                    <label class="text-sm" for="logo_file_<?php echo $optUid; ?>">Custom Logo Upload</label>
                    <div class="custom-file">
                        <input type="hidden" name="MAX_FILE_SIZE" value="5242880">
                        <input type="file" id="logo_file_<?php echo $optUid; ?>" class="custom-file-input input-logo-file" name="logo_file" accept="image/png,image/jpeg,image/webp" data-error-target="logo_file_error_<?php echo $optUid; ?>">
                        <span class="custom-file-label text-truncate" aria-hidden="true">Choose image...</span>
                    </div>
                    <small class="text-muted">PNG, JPG or WebP (max 5MB)</small>
                    <div id="logo_file_error_<?php echo $optUid; ?>" class="invalid-feedback d-block logo-file-error" role="alert"></div>
                </div>
                <div class="col-12 col-md-3 mb-2">
                    <label class="text-sm" for="logo_scale_<?php echo $optUid; ?>">Logo Scale: <strong class="logo-scale-value">20%</strong></label>
                    <input type="range" id="logo_scale_<?php echo $optUid; ?>" class="custom-range input-logo-scale" name="logo_scale" min="15" max="35" value="20" step="1" aria-valuetext="20 percent">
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
                <input type="text" id="filename_<?php echo $optUid; ?>" name="filename" value="" placeholder="My QR Code" class="form-control input-filename" required="required">
            </div>
        </div>

        <div class="col-sm-3 col-6">
            <div class="form-group">
                <label for="format_<?php echo $optUid; ?>">Format *</label>
                <select name="format" id="format_<?php echo $optUid; ?>" class="form-control select-format" required="required">
                    <option value="png" selected>PNG</option>
                    <option value="svg">SVG</option>
                    <option value="webp">WebP</option>
                    <option value="jpeg">JPEG</option>
                </select>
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
            'empty_label' => 'All',
            'users' => $allUsers ?? null,
            'col_class' => 'col-sm-3 col-6',
            'preserve_unavailable' => false,
        ]);
        ?>
    </div>
</div>
<?php endif; ?>

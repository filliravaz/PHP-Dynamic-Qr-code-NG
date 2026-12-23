<?php
$isDynamic = !empty($isDynamicQr) || (isset($_SERVER['PHP_SELF']) && basename($_SERVER['PHP_SELF']) === 'dynamic_qrcode.php') || (isset($_SERVER['SCRIPT_NAME']) && basename($_SERVER['SCRIPT_NAME']) === 'dynamic_qrcode.php');
?>
<div class="card card-outline card-primary sticky-top qr-preview-card" style="top: 75px; z-index: 10;">
    <div class="card-header py-2">
        <h2 class="card-title text-sm font-weight-bold"><i class="fas fa-eye mr-2" aria-hidden="true"></i>Live QR Preview</h2>
        <div class="card-tools">
            <?php if ($isDynamic): ?>
            <span class="badge badge-warning text-dark" id="qr-preview-badge"><i class="fas fa-info-circle mr-1" aria-hidden="true"></i> Dynamic Target Preview</span>
            <?php else: ?>
            <span class="badge badge-warning text-dark" id="qr-preview-badge"><i class="fas fa-exclamation-circle mr-1" aria-hidden="true"></i> Incomplete Static Preview</span>
            <?php endif; ?>
        </div>
    </div>
    <div class="card-body text-center p-3">
        <div class="qr-preview-container d-flex justify-content-center align-items-center mb-3" style="min-height: 250px; background: repeating-conic-gradient(#f1f3f5 0% 25%, #e9ecef 0% 50%) 50% / 20px 20px; border-radius: 8px; padding: 16px; border: 1px dashed #ced4da;">
            <canvas id="qr-preview-canvas" width="220" height="220" role="img" aria-label="Live QR code preview" style="max-width: 100%; height: auto; box-shadow: 0 4px 14px rgba(0,0,0,0.12); border-radius: 6px; background: #ffffff;"></canvas>
        </div>
        <div id="qr-preview-status" class="sr-only" role="status" aria-live="polite" aria-atomic="true"></div>
        <div id="qr-preview-error" role="alert" aria-live="assertive" aria-atomic="true"></div>

        <div id="qr-preview-notice" class="alert alert-warning qr-preview-disclaimer py-2 px-3 text-left small mb-3 border-0">
            <?php if ($isDynamic): ?>
            <i class="fas fa-exclamation-triangle mr-1" aria-hidden="true"></i>
            <strong>Dynamic QR Preview:</strong> This preview encodes your destination URL. The saved QR code will encode an auto-generated shortener slug; use <strong>Submit</strong> to generate the final file.
            <?php else: ?>
            <i class="fas fa-info-circle mr-1" aria-hidden="true"></i>
            <strong>Incomplete Fields:</strong> Fill in all required fields (*) with valid values to generate an exact static QR preview and enable preview PNG download.
            <?php endif; ?>
        </div>

        <div class="preview-details text-left text-muted small border-top pt-2">
            <div class="d-flex justify-content-between mb-1">
                <span><i class="fas fa-expand mr-1" aria-hidden="true"></i> Target Resolution:</span>
                <strong id="preview-size-label" class="text-dark">300 x 300 px</strong>
            </div>
            <div class="d-flex justify-content-between mb-1">
                <span><i class="fas fa-shield-alt mr-1" aria-hidden="true"></i> Precision / ECC:</span>
                <strong id="preview-ecc-label" class="text-dark text-right">Medium (15%)</strong>
            </div>
            <div class="d-flex justify-content-between mb-1">
                <span><i class="fas fa-palette mr-1" aria-hidden="true"></i> Colors:</span>
                <span>
                    <span id="preview-fg-swatch" style="display:inline-block; width:12px; height:12px; background:#000000; border-radius:2px; vertical-align:middle; border:1px solid #ccc;"></span>
                    <span id="preview-fg-hex" class="text-dark">#000000</span> /
                    <span id="preview-bg-swatch" style="display:inline-block; width:12px; height:12px; background:#ffffff; border-radius:2px; vertical-align:middle; border:1px solid #ccc;"></span>
                    <span id="preview-bg-hex" class="text-dark">#FFFFFF</span>
                </span>
            </div>
            <div class="d-flex justify-content-between mb-1">
                <span><i class="fas fa-icons mr-1" aria-hidden="true"></i> Center Emblem:</span>
                <strong id="preview-logo-label" class="text-dark">None</strong>
            </div>
            <div class="d-flex justify-content-between mb-2">
                <span><i class="fas fa-shapes mr-1" aria-hidden="true"></i> Block Mode:</span>
                <strong id="preview-block-label" class="text-dark">Square (Standard)</strong>
            </div>
            <div class="text-truncate mb-3 p-2 bg-light rounded" style="font-family: monospace; font-size: 11px;">
                <i class="fas fa-qrcode mr-1 text-primary" aria-hidden="true"></i> <span id="preview-data-label">https://example.com</span>
            </div>
            <button type="button" class="btn btn-sm btn-outline-primary btn-block" id="btn-download-preview" aria-describedby="preview-download-help" disabled>
                <i class="fas fa-download mr-1" aria-hidden="true"></i> Download Preview PNG (240px)
            </button>
            <small id="preview-download-help" class="form-text text-muted text-center mt-1">
                <?php if ($isDynamic): ?>
                Preview download is disabled for dynamic QR codes. Use <strong>Submit</strong> to save the final shortener QR code.
                <?php else: ?>
                Quick 240px preview image. Use <strong>Submit</strong> to save full-resolution exports.
                <?php endif; ?>
            </small>
        </div>
    </div>
</div>

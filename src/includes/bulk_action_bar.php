<?php
/**
 * Shared bulk-action bar partial for QR code tables.
 *
 * Expected variable:
 * - $bulkActionType (string): 'dynamic' or 'static'
 */
$bulkActionType = isset($bulkActionType) ? (string)$bulkActionType : 'dynamic';
?>
    <div class="col-12">
        <?php echo renderLiveAlertContainer('err-msg'); ?>
    </div>
    <div class="col-12" id="bulk-action-div" style="display: none;">
        <div class="bulk-action-wrapper">
            <form id="bulk-action" action="bulk_action.php" method="POST" data-type="<?php echo htmlspecialchars($bulkActionType, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>">
                <input type="hidden" name="type" value="<?php echo htmlspecialchars($bulkActionType, ENT_QUOTES, 'UTF-8'); ?>">
                <div class="bulk-action-bar d-flex flex-wrap align-items-center justify-content-between" role="region" aria-label="Bulk actions">
                    <div class="bulk-action-summary d-flex align-items-center flex-wrap">
                        <span id="bulk-selected-count" class="bulk-selected-count font-weight-bold" aria-live="polite" aria-atomic="true">0 QR codes selected</span>
                        <button type="button" id="bulk-clear-btn" class="btn btn-link btn-sm p-0 ml-3 bulk-clear-btn">Clear selection</button>
                    </div>
                    <div class="bulk-action-controls d-flex align-items-center flex-wrap">
                        <button type="button" id="bulk-download-btn" class="btn btn-primary btn-sm mr-2" data-bulk-action="download">
                            <i class="fas fa-file-archive mr-1" aria-hidden="true"></i><span class="bulk-btn-label">Download ZIP</span>
                        </button>
                        <button type="button" id="bulk-delete-btn" class="btn btn-danger btn-sm" data-bulk-action="delete">
                            <i class="fas fa-trash mr-1" aria-hidden="true"></i><span class="bulk-btn-label">Delete selected</span>
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

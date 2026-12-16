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
            <form id="bulk-action" action="bulk_action.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>">
                <div class="col-sm-12 mb-2" style="margin-left: 10px">
                    <div class="row">
                        <div class="col-5 col-md-2">
                            <label for="bulk-action-select" class="sr-only">Bulk action</label>
                            <div class="input-group">
                                <select id="bulk-action-select" name="action" class="form-control">
                                    <option value="download" selected>Download</option>
                                    <option value="delete">Delete</option>
                                </select>
                                <input type="hidden" name="type" value="<?php echo htmlspecialchars($bulkActionType, ENT_QUOTES, 'UTF-8'); ?>">
                                <button type="submit" class="btn btn-primary">Apply</button>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>

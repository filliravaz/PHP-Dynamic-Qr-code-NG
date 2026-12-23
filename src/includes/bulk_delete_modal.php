<?php
/**
 * Shared accessible bulk delete confirmation modal partial for QR code tables.
 *
 * Expected variable:
 * - $bulkActionType (string): 'dynamic' or 'static'
 */
$bulkActionType = isset($bulkActionType) ? (string)$bulkActionType : 'dynamic';
$bulkActionTypeAttr = ($bulkActionType === 'static') ? 'static' : 'dynamic';
?>
<!-- Bulk Delete Confirmation Modal -->
<div class="modal fade" id="bulk-delete-modal" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="bulk-delete-modal-title" aria-describedby="bulk-delete-modal-desc" data-type="<?php echo htmlspecialchars($bulkActionTypeAttr, ENT_QUOTES, 'UTF-8'); ?>">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h4" id="bulk-delete-modal-title">Confirm bulk deletion</h2>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <p id="bulk-delete-modal-desc" class="mb-3"></p>
                <div class="bulk-delete-preview border rounded px-3 py-2" id="bulk-delete-preview">
                    <ul class="list-unstyled mb-0 bulk-delete-preview-list" id="bulk-delete-preview-list"></ul>
                    <p class="mb-0 mt-1 small text-muted d-none" id="bulk-delete-preview-more"></p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" id="bulk-delete-cancel-btn" data-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="bulk-delete-confirm-btn">
                    <i class="fas fa-trash mr-1" aria-hidden="true"></i><span class="bulk-confirm-label">Delete selected</span>
                </button>
            </div>
        </div>
    </div>
</div>
<!-- /.Bulk Delete Confirmation Modal -->

<?php
/**
 * Shared accessible delete confirmation modal partial.
 *
 * Expected variables:
 * - $deleteModalAction (string): Form action target (e.g. 'dynamic_qrcode.php')
 * - $deleteModalMessage (string): Confirmation message displayed in the modal body
 * - $deleteModalTitle (string, optional): Modal heading text (default: 'Confirm deletion')
 */
$deleteModalAction = isset($deleteModalAction) ? (string)$deleteModalAction : '';
$deleteModalTitle = isset($deleteModalTitle) && $deleteModalTitle !== '' ? (string)$deleteModalTitle : 'Confirm deletion';
$deleteModalMessage = isset($deleteModalMessage) ? (string)$deleteModalMessage : 'Are you sure you want to delete this row?';
?>
<!-- Delete Confirmation Modal -->
<div class="modal fade" id="delete-modal" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="delete-modal-title" aria-describedby="delete-modal-desc">
    <div class="modal-dialog" role="document">
        <form action="<?php echo htmlspecialchars($deleteModalAction, ENT_QUOTES, 'UTF-8'); ?>" method="POST">
            <!-- Modal content -->
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title h4" id="delete-modal-title"><?php echo htmlspecialchars($deleteModalTitle, ENT_QUOTES, 'UTF-8'); ?></h2>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="del_id" id="del_id" value="">
                    <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>">
                    <p id="delete-modal-desc"><?php echo htmlspecialchars($deleteModalMessage, ENT_QUOTES, 'UTF-8'); ?></p>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-danger">Delete</button>
                    <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
                </div>
            </div>
        </form>
    </div>
</div>
<!-- /.Delete Confirmation Modal -->

<div class="row">
    <?php
    $bulkActionType = 'dynamic';
    include BASE_PATH . '/includes/bulk_action_bar.php';
    ?>
    <div class="col-12">
        <div class="card">
            <div class="card-body table-responsive p-0">
      <table class="table table-striped table-bordered">
        <?php
        echo renderAccessibleTableHeader('Dynamic QR codes list', [
            [
                'label' => '<input type="checkbox" id="bulk-select-all" name="bulk-select" value="1"><label for="bulk-select-all" class="sr-only">Select all dynamic QR codes</label>',
                'allow_html' => true,
            ],
            'ID',
            'Owner',
            'Filename',
            'Unique redirect identifier',
            'URL',
            'Qr code',
            'Scan',
            'Status',
            'Operations',
        ]);
        ?>
        <tbody>
            <?php foreach ($rows as $row): ?>
            <?php
            $rowId = (int)$row['id'];
            $rowFilename = trim((string)($row['filename'] ?? ''));
            $rowSelectLabel = $rowFilename !== ''
                ? sprintf('Select dynamic QR code %s (ID %d)', $rowFilename, $rowId)
                : sprintf('Select dynamic QR code ID %d', $rowId);
            ?>
            <tr>
                <td><input type="checkbox" id="select-row-<?php echo $rowId; ?>" name="action[]" value="<?php echo $rowId; ?>" data-filename="<?php echo htmlspecialchars($rowFilename, ENT_QUOTES, 'UTF-8'); ?>"><label for="select-row-<?php echo $rowId; ?>" class="sr-only"><?php echo htmlspecialchars($rowSelectLabel, ENT_QUOTES, 'UTF-8'); ?></label></td>
                <td><?php echo (int)$row['id']; ?></td>
                <td>
                    <?php
                    if (!empty($row['owner_username'])) {
                        echo htmlspecialchars($row['owner_username'], ENT_QUOTES, 'UTF-8');
                    } elseif (!empty($row['id_owner'])) {
                        require_once BASE_PATH . '/lib/Users/Users.php';
                        $users = new Users();
                        $user = $users->getUser($row['id_owner']);
                        echo ($user !== null) ? htmlspecialchars($user["username"], ENT_QUOTES, 'UTF-8') : "";
                    } else {
                        echo "";
                    }
                    ?>
                </td>
                <td><?php echo htmlspecialchars($row['filename'], ENT_QUOTES, 'UTF-8'); ?></td>
                <td><?php echo htmlspecialchars($row['identifier'], ENT_QUOTES, 'UTF-8'); ?></td>
                <td><?php echo htmlspecialchars($row['link'], ENT_QUOTES, 'UTF-8'); ?></td>
                <td>
                    <?php
                    $qrFilename = trim((string)($row['filename'] ?? ''));
                    $qrAlt = ($qrFilename !== '')
                        ? 'QR code for ' . $qrFilename
                        : 'QR code #' . (int)$row['id'];
                    echo '<img src="download.php?type=dynamic&amp;id=' . (int)$row['id'] . '&amp;view=1" width="100" height="100" loading="lazy" decoding="async" alt="' . htmlspecialchars($qrAlt, ENT_QUOTES, 'UTF-8') . '">';
                    ?>
                </td>
                <td><?php echo htmlspecialchars($row['scan'], ENT_QUOTES, 'UTF-8'); ?></td>
                <td><?php echo htmlspecialchars($row['state'], ENT_QUOTES, 'UTF-8'); ?></td>
                <td>
                    <?php
                    echo renderTableRowActions([
                        'id' => $rowId,
                        'entity' => 'dynamic QR code',
                        'label' => $rowFilename,
                        'edit_url' => 'dynamic_qrcode.php?edit=true&id=' . $rowId,
                        'download_url' => 'download.php?type=dynamic&id=' . $rowId,
                    ]);
                    ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
   </div><!-- /.Card body -->
   
   <div class="card-footer clearfix">
       <?php echo paginationLinks($page, $total_pages, 'dynamic_qrcodes.php'); ?>
       </div><!-- /.Card footer -->
       
        </div><!-- /.Card -->
    </div><!-- /.col -->
</div><!-- /.row -->

<?php
$deleteModalAction = 'dynamic_qrcode.php';
$deleteModalTitle = 'Confirm deletion';
$deleteModalMessage = 'Are you sure you want to delete this row? Proceeding with the cancellation it will no longer be possible to recover the unique identifier and you will delete the created QR code from the server.';
include BASE_PATH . '/includes/delete_modal.php';

$bulkActionType = 'dynamic';
include BASE_PATH . '/includes/bulk_delete_modal.php';
?>

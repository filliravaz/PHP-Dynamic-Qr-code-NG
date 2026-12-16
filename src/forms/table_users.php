<div class="row">
    <div class="col-12">
        <div class="card">
            <div class="card-body table-responsive p-0">
      <table class="table table-striped table-bordered">
        <?php
        echo renderAccessibleTableHeader('Users list', [
            ['label' => 'ID', 'width' => '5%'],
            ['label' => 'Username', 'width' => '45%'],
            ['label' => 'Type', 'width' => '40%'],
            ['label' => 'Actions', 'width' => '10%'],
        ]);
        ?>
        <tbody>
            <?php foreach ($rows as $row): ?>
            <tr>
                <td><?php echo (int)$row['id']; ?></td>
                <td><?php echo htmlspecialchars($row['username'], ENT_QUOTES, 'UTF-8'); ?></td>
                <td><?php echo htmlspecialchars($row['type'], ENT_QUOTES, 'UTF-8'); ?></td>
                <td>
                    <?php
                    echo renderTableRowActions([
                        'id' => (int)$row['id'],
                        'entity' => 'user',
                        'label' => $row['username'] ?? '',
                        'edit_url' => 'user.php?edit=true&id=' . (int)$row['id'],
                    ]);
                    ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
   </div><!-- /.Card body -->
   
   <div class="card-footer clearfix">
       <?php echo paginationLinks($page, $total_pages, 'users.php'); ?>
       </div><!-- /.Card footer -->
       
        </div><!-- /.Card -->
    </div><!-- /.col -->
</div><!-- /.row -->

<?php
$deleteModalAction = 'user.php';
$deleteModalTitle = 'Confirm deletion';
$deleteModalMessage = 'Are you sure you want to delete this row?';
include BASE_PATH . '/includes/delete_modal.php';
?>

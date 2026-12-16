<?php
require_once 'config/config.php';
session_start();
require_once BASE_PATH . '/includes/auth_validate.php';
require_once BASE_PATH . '/lib/DynamicQrcode/DynamicQrcode.php';

getCsrfToken();
$flashMessages = consumeFlashMessages();
releaseSessionLock();

$db = getDbInstance();
$dynamic_qrcode = new DynamicQrcode();

$prefix = defined('DATABASE_PREFIX') ? DATABASE_PREFIX : '';
$order_table = $prefix . 'dynamic_qrcodes';
$allowed_columns = array('id', 'id_owner', 'filename', 'identifier', 'link', 'qrcode', 'scan', 'state', 'created_at', 'updated_at');
$select = array(
    $order_table . '.id',
    $order_table . '.id_owner',
    $order_table . '.filename',
    $order_table . '.identifier',
    $order_table . '.link',
    $order_table . '.qrcode',
    $order_table . '.scan',
    $order_table . '.state',
    $order_table . '.created_at',
    $order_table . '.updated_at',
    'u.username AS owner_username'
);
$search_fields = array('filename', 'identifier', 'link');
require_once BASE_PATH . '/includes/search_order.php';
$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT);
if (!$page || $page < 1) {
    $page = 1;
}
$db->pageLimit = 15;

if($_SESSION['type'] !== 'super') {
    $db->where($order_table . '.id_owner', (int)$_SESSION['user_id']);
}

// Deferred-join pagination: resolve at most 15 primary keys on the base table first,
// then fetch wide columns and join users only for those IDs.
$idRows = $db->arraybuilder()->paginate('dynamic_qrcodes', $page, array($order_table . '.id'));
$total_pages = $db->totalPages;

$ids = array();
if (is_array($idRows)) {
    foreach ($idRows as $idRow) {
        if (isset($idRow['id'])) {
            $ids[] = (int)$idRow['id'];
        }
    }
}

if (empty($ids)) {
    $rows = array();
} else {
    $db->where($order_table . '.id', $ids, 'IN');
    $db->join('users u', 'u.id = ' . $order_table . '.id_owner', 'LEFT');
    $fetchedRows = $db->arraybuilder()->get('dynamic_qrcodes', null, $select);
    $rowsById = array();
    if (is_array($fetchedRows)) {
        foreach ($fetchedRows as $fetchedRow) {
            $rowsById[(int)$fetchedRow['id']] = $fetchedRow;
        }
    }
    $rows = array();
    foreach ($ids as $id) {
        if (isset($rowsById[$id])) {
            $rows[] = $rowsById[$id];
        }
    }
}
$pageTitle = 'Dynamic QR Codes';
?>


<!DOCTYPE html>
<html lang="en">
    <head>
    <?php include './includes/head.php'; ?>
    </head>
<body class="hold-transition sidebar-mini layout-fixed layout-navbar-fixed layout-footer-fixed">
<div class="wrapper">
  <!-- Navbar -->
  <?php include './includes/navbar.php'; ?>
  <!-- /.navbar -->

  <!-- Main Sidebar Container -->
  <?php include './includes/sidebar.php'; ?>
    <!-- /.Main Sidebar Container -->

  <!-- Content Wrapper. Contains page content -->
  <main id="main-content" class="content-wrapper" tabindex="-1">
    <!-- Content Header -->
    <div class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
            
          <div class="col-sm-6">
            <h1 class="m-0 text-dark">Dynamic Qr codes</h1>
          </div><!-- /.col -->
          
          <div class="col-sm-6">
            <ol class="breadcrumb float-sm-right">
                <li class="breadcrumb-item">
                  <a href="dynamic_qrcode.php" class="btn btn-success"><i class="fa fa-plus"></i> Add new</a>
                </li>
            </ol>
          </div><!-- /.col -->
        </div><!-- /.row -->
      </div><!-- /.container-fluid -->
    </div><!-- /.content-header -->
    
    <!-- Flash message-->
    <?php include BASE_PATH . '/includes/flash_messages.php'; ?>
    <!-- /.Flash message-->
            
    <!-- Filters -->
    <?php $options = $dynamic_qrcode->setOrderingValues();
          include BASE_PATH . '/forms/filters.php'; ?>  
    <!-- /.Filters-->
    
    <!-- Main content -->
    <section class="content">
      <div class="container-fluid">
          
        <!-- Table -->
        <?php include BASE_PATH . '/forms/table_dynamic.php'; ?>
        <!-- /.Table -->
    
        </div><!-- /.container-fluid -->
    </section>
  </main><!-- /.content-wrapper -->

    <!-- Footer and scripts -->
    <?php include './includes/footer.php'; ?>
    <!-- /.Footer and scripts -->
</body>
</html>

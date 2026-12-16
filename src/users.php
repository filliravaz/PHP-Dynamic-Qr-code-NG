<?php
require_once 'config/config.php';
session_start();
require_once BASE_PATH . '/includes/auth_validate.php';
require_once BASE_PATH . '/lib/Users/Users.php';

$db = getDbInstance();
$users = new Users();

if ($_SESSION['type'] !== 'super')
    $users->failure('Only a "super admin" account can access the admin listing page', 'Location: index.php');

getCsrfToken();
$flashMessages = consumeFlashMessages();
releaseSessionLock();

$prefix = defined('DATABASE_PREFIX') ? DATABASE_PREFIX : '';
$order_table = $prefix . 'users';
$allowed_columns = array('id', 'username', 'type');
$select = array(
    $order_table . '.id',
    $order_table . '.username',
    $order_table . '.type'
);
$search_fields = array('username');
require_once BASE_PATH . '/includes/search_order.php';
$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT);
if (!$page || $page < 1) {
    $page = 1;
}
$db->pageLimit = 15;
$idRows = $db->arraybuilder()->paginate('users', $page, array($order_table . '.id'));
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
    $fetchedRows = $db->arraybuilder()->get('users', null, $select);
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
$pageTitle = 'Users';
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
    <!-- Content Header (Page header) -->
    <div class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
            
          <div class="col-sm-6">
            <h1 class="m-0 text-dark">Users</h1>
          </div><!-- /.col -->
          
          <div class="col-sm-6">
            <ol class="breadcrumb float-sm-right">
                <li class="breadcrumb-item">
                  <a href="user.php" class="btn btn-success"><i class="fa fa-plus"></i> Add new</a>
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
    <?php   $options = $users->setOrderingValues();
            include BASE_PATH . '/forms/filters.php'; ?>
    <!-- /.Filters -->

    <!-- Main content -->
    <section class="content">
      <div class="container-fluid">
          
            <!-- Table -->
            <?php include BASE_PATH . '/forms/table_users.php'; ?>
            <!-- /.Table -->

        </div><!-- /.container-fluid -->
    </section>
  </main><!-- /.content-wrapper -->

    <!-- Footer and scripts -->
    <?php include './includes/footer.php'; ?>
    <!-- /.Footer and scripts -->
</body>
</html>

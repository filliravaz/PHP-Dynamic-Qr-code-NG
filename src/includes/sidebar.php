
  <aside class="main-sidebar sidebar-dark-primary elevation-4">
    <!-- Brand Logo -->
    <a href="./index.php" class="brand-link">
      <img src="dist/img/Symbol_WhiteBlue.png" alt="" class="brand-image"
           style="opacity: .8">
      <span class="brand-text font-weight-light">Qrcode Generator</span>
    </a>

    <!-- Sidebar -->
    <div class="sidebar">
       <!--Sidebar user panel (optional) 
      <div class="user-panel mt-3 pb-3 mb-3 d-flex">
        <div class="image">
          <img src="dist/img/avatar5.png" class="img-circle elevation-2" alt="User Image">
        </div>
        <div class="info">
          <a href="#" class="d-block">Superadmin</a>
        </div>
      </div>

      -->
      <!-- Sidebar Menu -->
      <?php
        $isDynamicSection = in_array(CURRENT_PAGE, ['dynamic_qrcodes.php', 'dynamic_qrcode.php'], true);
        $isStaticSection = in_array(CURRENT_PAGE, ['static_qrcodes.php', 'static_qrcode.php'], true);
        $isUsersSection = in_array(CURRENT_PAGE, ['users.php', 'user.php'], true);
      ?>
      <nav class="mt-2" aria-label="Primary navigation">
        <ul class="nav nav-pills nav-sidebar flex-column nav-legacy" data-widget="treeview" data-accordion="false">
          <!-- Add icons to the links using the .nav-icon class
               with font-awesome or any other icon font library -->
         <li class="nav-item">
           <a href="./index.php" class="nav-link<?php echo (CURRENT_PAGE === 'index.php') ? ' active' : ''; ?>"<?php echo (CURRENT_PAGE === 'index.php') ? ' aria-current="page"' : ''; ?>>
             <i class="nav-icon fas fa-tachometer-alt" aria-hidden="true"></i>
             <p>
               Dashboard
             </p>
           </a>
         </li>
          <li class="nav-item has-treeview<?php echo $isDynamicSection ? ' menu-open' : ''; ?>">
            <a href="#" class="nav-link<?php echo $isDynamicSection ? ' active' : ''; ?>" role="button" aria-expanded="<?php echo $isDynamicSection ? 'true' : 'false'; ?>" aria-controls="sidebar-dynamic-qr-menu">
              <i class="nav-icon fa fa-qrcode" aria-hidden="true"></i>
              <p>
                Dynamic Qr codes
                <i class="right fas fa-angle-left" aria-hidden="true"></i>
              </p>
            </a>
            <ul id="sidebar-dynamic-qr-menu" class="nav nav-treeview">
              <li class="nav-item">
                <a href="./dynamic_qrcodes.php" class="nav-link<?php echo (CURRENT_PAGE === 'dynamic_qrcodes.php') ? ' active' : ''; ?>"<?php echo (CURRENT_PAGE === 'dynamic_qrcodes.php') ? ' aria-current="page"' : ''; ?>>
                  <i class="far fa-circle nav-icon" aria-hidden="true"></i>
                  <p>List all<span class="sr-only"> dynamic QR codes</span></p>
                </a>
              </li>
              <li class="nav-item">
                <a href="./dynamic_qrcode.php" class="nav-link<?php echo (CURRENT_PAGE === 'dynamic_qrcode.php') ? ' active' : ''; ?>"<?php echo (CURRENT_PAGE === 'dynamic_qrcode.php') ? ' aria-current="page"' : ''; ?>>
                  <i class="far fa-circle nav-icon" aria-hidden="true"></i>
                  <p>Add new<span class="sr-only"> dynamic QR code</span></p>
                </a>
              </li>
            </ul>
          </li>
            <li class="nav-item has-treeview<?php echo $isStaticSection ? ' menu-open' : ''; ?>">
                <a href="#" class="nav-link<?php echo $isStaticSection ? ' active' : ''; ?>" role="button" aria-expanded="<?php echo $isStaticSection ? 'true' : 'false'; ?>" aria-controls="sidebar-static-qr-menu">
                    <i class="nav-icon fa fa-qrcode" aria-hidden="true"></i>
                    <p>
                        Static Qr codes
                        <i class="right fas fa-angle-left" aria-hidden="true"></i>
                    </p>
                </a>
                <ul id="sidebar-static-qr-menu" class="nav nav-treeview">
                    <li class="nav-item">
                        <a href="./static_qrcodes.php" class="nav-link<?php echo (CURRENT_PAGE === 'static_qrcodes.php') ? ' active' : ''; ?>"<?php echo (CURRENT_PAGE === 'static_qrcodes.php') ? ' aria-current="page"' : ''; ?>>
                            <i class="far fa-circle nav-icon" aria-hidden="true"></i>
                            <p>List all<span class="sr-only"> static QR codes</span></p>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="./static_qrcode.php" class="nav-link<?php echo (CURRENT_PAGE === 'static_qrcode.php') ? ' active' : ''; ?>"<?php echo (CURRENT_PAGE === 'static_qrcode.php') ? ' aria-current="page"' : ''; ?>>
                            <i class="far fa-circle nav-icon" aria-hidden="true"></i>
                            <p>Add new<span class="sr-only"> static QR code</span></p>
                        </a>
                    </li>
                </ul>
            </li>
          <?php if (isset($_SESSION['type']) && $_SESSION['type'] === 'super'): ?>
          <li class="nav-item">
            <a href="./users.php" class="nav-link<?php echo $isUsersSection ? ' active' : ''; ?>"<?php echo $isUsersSection ? ' aria-current="page"' : ''; ?>>
                <i class="fas fa-users nav-icon" aria-hidden="true"></i>
              <p>Users</p>
            </a>
          </li>
          <?php endif; ?>
        </ul>
      </nav>
      <!-- /.sidebar-menu -->
    </div>
    <!-- /.sidebar -->
  </aside>

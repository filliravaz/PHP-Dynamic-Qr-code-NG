<?php
if (isset($_SESSION['success'])) {
    echo '
<section class="content">
  <div class="container-fluid">
    <div class="row">
          <div class="col-12">
              <div class="card-body p-0">
                ' . renderAlert('success', $_SESSION['success'], [
                    'dismissible' => true,
                    'icon' => 'icon fas fa-check',
                    'title' => 'Success!',
                ]) . '
              </div>
          </div>
    </div>
  </div>
</section>';
    unset($_SESSION['success']);
}

if (isset($_SESSION['failure'])) {
    echo '
<section class="content">
  <div class="container-fluid">
    <div class="row">
          <div class="col-12">
              <div class="card-body p-0">
                ' . renderAlert('danger', $_SESSION['failure'], [
                    'dismissible' => true,
                    'icon' => 'fas fa-times',
                    'title' => 'Oops!',
                ]) . '
              </div>
          </div>
    </div>
  </div>
</section>';
    unset($_SESSION['failure']);
}

if (isset($_SESSION['info'])) {
    echo '
<section class="content">
  <div class="container-fluid">
    <div class="row">
          <div class="col-12">
              <div class="card-body p-0">
                ' . renderAlert('info', $_SESSION['info'], [
                    'dismissible' => true,
                    'icon' => 'fas fa-info-circle',
                ]) . '
              </div>
          </div>
    </div>
  </div>
</section>';
    unset($_SESSION['info']);
}
?>

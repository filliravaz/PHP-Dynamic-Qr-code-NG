<?php
$hasPreExtractedFlash = isset($flashMessages) && is_array($flashMessages);
$flashSuccess = $hasPreExtractedFlash ? ($flashMessages['success'] ?? null) : ($_SESSION['success'] ?? null);
$flashFailure = $hasPreExtractedFlash ? ($flashMessages['failure'] ?? null) : ($_SESSION['failure'] ?? null);
$flashInfo = $hasPreExtractedFlash ? ($flashMessages['info'] ?? null) : ($_SESSION['info'] ?? null);

if ($flashSuccess !== null) {
    echo '
<section class="content">
  <div class="container-fluid">
    <div class="row">
          <div class="col-12">
              <div class="card-body p-0">
                ' . renderAlert('success', $flashSuccess, [
                    'dismissible' => true,
                    'icon' => 'icon fas fa-check',
                    'title' => 'Success!',
                ]) . '
              </div>
          </div>
    </div>
  </div>
</section>';
    if (!$hasPreExtractedFlash) {
        unset($_SESSION['success']);
    }
}

if ($flashFailure !== null) {
    echo '
<section class="content">
  <div class="container-fluid">
    <div class="row">
          <div class="col-12">
              <div class="card-body p-0">
                ' . renderAlert('danger', $flashFailure, [
                    'dismissible' => true,
                    'icon' => 'fas fa-times',
                    'title' => 'Oops!',
                ]) . '
              </div>
          </div>
    </div>
  </div>
</section>';
    if (!$hasPreExtractedFlash) {
        unset($_SESSION['failure']);
    }
}

if ($flashInfo !== null) {
    echo '
<section class="content">
  <div class="container-fluid">
    <div class="row">
          <div class="col-12">
              <div class="card-body p-0">
                ' . renderAlert('info', $flashInfo, [
                    'dismissible' => true,
                    'icon' => 'fas fa-info-circle',
                ]) . '
              </div>
          </div>
    </div>
  </div>
</section>';
    if (!$hasPreExtractedFlash) {
        unset($_SESSION['info']);
    }
}
?>

<?php
require_once 'config/config.php';
session_start();
require_once BASE_PATH . '/includes/auth_validate.php';

$generalErrors = [];
$fieldErrors = [];
$fieldLabels = [
    'current_password' => 'Current Password',
    'new_password'     => 'New Password',
    'confirm_password' => 'Confirm New Password',
];
$isFirstLogin = !empty($_SESSION['must_change_password']);

$pwAttempts = (int)($_SESSION['pwd_change_attempts'] ?? 0);
$pwStart = (int)($_SESSION['pwd_change_start'] ?? time());

// If the 15-minute window has expired, clear session counters and reinitialize
if ((time() - $pwStart) >= 900) {
    if (isset($_SESSION['pwd_change_attempts']) || isset($_SESSION['pwd_change_start'])) {
        withSessionWrite(function () {
            unset($_SESSION['pwd_change_attempts'], $_SESSION['pwd_change_start']);
        });
    }
    $pwAttempts = 0;
    $pwStart = time();
}

$isRateLimited = ($pwAttempts >= 5);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($isRateLimited) {
        releaseSessionLock();
        usleep(250000);
        $generalErrors[] = 'Too many failed password change attempts. Please wait 15 minutes before trying again.';
    } elseif (!validateCsrfToken()) {
        releaseSessionLock();
        $generalErrors[] = 'Invalid or expired CSRF token. Please try again.';
    } else {
        releaseSessionLock();
        $current_password = (string)($_POST['current_password'] ?? '');
        $new_password     = (string)($_POST['new_password'] ?? '');
        $confirm_password = (string)($_POST['confirm_password'] ?? '');

        $db = getDbInstance();
        $db->where('id', (int)$_SESSION['user_id']);
        $user = $db->getOne('users');

        if (!$user || !password_verify($current_password, $user['password'])) {
            withSessionWrite(function () use ($pwAttempts) {
                $_SESSION['pwd_change_attempts'] = $pwAttempts + 1;
                if (empty($_SESSION['pwd_change_start'])) {
                    $_SESSION['pwd_change_start'] = time();
                }
            });
            usleep(250000);
            $fieldErrors['current_password'] = 'Current password is incorrect.';
        } elseif (strlen($new_password) < 8) {
            $fieldErrors['new_password'] = 'New password must be at least 8 characters long.';
        } elseif ($new_password !== $confirm_password) {
            $fieldErrors['confirm_password'] = 'New password and confirmation do not match.';
        } elseif (password_verify($new_password, $user['password'])) {
            $fieldErrors['new_password'] = 'New password cannot be the same as your current or default password.';
        } else {
            $newHash = password_hash($new_password, PASSWORD_DEFAULT);
            $newSessionVersion = (int)($user['session_version'] ?? 1) + 1;
            $db->where('id', (int)$_SESSION['user_id']);
            $updated = $db->update('users', [
                'password' => $newHash,
                'must_change_password' => 0,
                'series_id' => null,
                'remember_token' => null,
                'expires' => null,
                'session_version' => $newSessionVersion
            ]);

            if ($updated) {
                clearAuthCookie();
                withSessionWrite(function () use ($newSessionVersion) {
                    session_regenerate_id(true);
                    $_SESSION['session_version'] = $newSessionVersion;
                    unset($_SESSION['must_change_password'], $_SESSION['pwd_change_attempts'], $_SESSION['pwd_change_start']);
                    $_SESSION['success'] = 'Password changed successfully! You may now access the application.';
                });
                header('Location: index.php');
                exit;
            } else {
                $generalErrors[] = 'Failed to update password. Please try again.';
            }
        }
    }
}
getCsrfToken();
releaseSessionLock();
$pageTitle = 'Change Password';
$pageAssets = ['auth-pages'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php include './includes/head.php'; ?>
</head>
<body class="hold-transition login-page" style="min-height: 512.391px;">
<a class="sr-only sr-only-focusable skip-link" href="#main-content">Skip to main content</a>
<main id="main-content" tabindex="-1">
<div class="login-box" style="width: 440px;">
    <div class="login-logo">
        <img src="dist/img/DynamicQRCode_Original.png" style="width: 90%; height: auto;" alt="QR Code Generator">
    </div>

    <div class="card card-outline card-primary">
        <div class="card-header text-center">
            <h1 class="h3 mb-0"><strong>Change Password</strong></h1>
        </div>
        <div class="card-body login-card-body">
            <?php if ($isFirstLogin): ?>
                <?php echo renderAlert(
                    'warning',
                    'For security reasons, you must change the default password before proceeding.',
                    [
                        'dismissible' => false,
                        'icon' => 'icon fas fa-exclamation-triangle',
                        'title' => 'Action Required:',
                    ]
                ); ?>
            <?php else: ?>
                <p class="login-box-msg">Enter your current password and choose a strong new password.</p>
            <?php endif; ?>

            <?php if (!empty($generalErrors) || !empty($fieldErrors)): ?>
                <?php echo renderErrorSummaryAlert($generalErrors, $fieldErrors, $fieldLabels, ['dismissible' => false]); ?>
            <?php endif; ?>

            <form method="POST" action="change_password.php">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(getCsrfToken(), ENT_QUOTES, 'UTF-8'); ?>">
                <?php echo renderRequiredFieldsLegend(); ?>

                <div class="form-group mb-3">
                    <?php echo renderFormLabel('current_password', 'Current Password', '', false, true); ?>
                    <div class="input-group">
                        <input type="password" name="current_password" id="current_password" class="form-control<?php echo !empty($fieldErrors['current_password']) ? ' is-invalid' : ''; ?>" placeholder="Current Password" required aria-required="true" autocomplete="current-password"<?php echo renderFieldValidationAttrs('current_password', $fieldErrors); ?>>
                        <div class="input-group-append">
                            <div class="input-group-text"><span class="fas fa-lock" aria-hidden="true"></span></div>
                        </div>
                    </div>
                    <?php echo renderFieldErrorFeedback('current_password', $fieldErrors); ?>
                </div>

                <div class="form-group mb-3">
                    <?php echo renderFormLabel('new_password', 'New Password (min 8 characters)', '', false, true); ?>
                    <div class="input-group">
                        <input type="password" name="new_password" id="new_password" class="form-control<?php echo !empty($fieldErrors['new_password']) ? ' is-invalid' : ''; ?>" placeholder="New Password" required aria-required="true" minlength="8" autocomplete="new-password"<?php echo renderFieldValidationAttrs('new_password', $fieldErrors); ?>>
                        <div class="input-group-append">
                            <div class="input-group-text"><span class="fas fa-key" aria-hidden="true"></span></div>
                        </div>
                    </div>
                    <?php echo renderFieldErrorFeedback('new_password', $fieldErrors); ?>
                </div>

                <div class="form-group mb-3">
                    <?php echo renderFormLabel('confirm_password', 'Confirm New Password', '', false, true); ?>
                    <div class="input-group">
                        <input type="password" name="confirm_password" id="confirm_password" class="form-control<?php echo !empty($fieldErrors['confirm_password']) ? ' is-invalid' : ''; ?>" placeholder="Confirm New Password" required aria-required="true" minlength="8" autocomplete="new-password"<?php echo renderFieldValidationAttrs('confirm_password', $fieldErrors); ?>>
                        <div class="input-group-append">
                            <div class="input-group-text"><span class="fas fa-check" aria-hidden="true"></span></div>
                        </div>
                    </div>
                    <?php echo renderFieldErrorFeedback('confirm_password', $fieldErrors); ?>
                </div>

                <div class="row">
                    <div class="col-8">
                        <button type="submit" form="change-password-logout-form" class="btn btn-default btn-block text-muted"><i class="fas fa-sign-out-alt"></i> Logout</button>
                    </div>
                    <div class="col-4">
                        <button type="submit" class="btn btn-primary btn-block">Update</button>
                    </div>
                </div>
            </form>
            <form id="change-password-logout-form" action="logout.php" method="POST" style="display: none;">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(getCsrfToken(), ENT_QUOTES, 'UTF-8'); ?>"/>
            </form>
        </div>
    </div>
</div>
</main>
<?php include './includes/footer.php'; ?>
</body>
</html>

<?php
require_once 'config/config.php';
session_start();

// If User has already logged in, redirect to dashboard page.
if (isset($_SESSION['user_logged_in']) && $_SESSION['user_logged_in'] === TRUE)
{
	releaseSessionLock();
	header('Location: index.php');
	exit;
}

// If user has previously selected "remember me option": 
if (isset($_COOKIE['series_id']) && isset($_COOKIE['remember_token']))
{
	releaseSessionLock();
	// Get and strictly validate user credentials from cookies.
	$series_id = validateRememberMeCookieToken($_COOKIE['series_id'], 16, 60);
	$remember_token = validateRememberMeCookieToken($_COOKIE['remember_token'], 16, 128);
	if ($series_id === null || $remember_token === null)
	{
		clearAuthCookie();
		header('Location: login.php');
		exit;
	}
	$db = getDbInstance();
	// Get user By series ID: 
	$db->where('series_id', (string)$series_id);
	$row = $db->getOne('users');

	if ($db->count >= 1 && !empty($row['remember_token']))
	{
		// User found. verify remember token
		if (password_verify($remember_token, $row['remember_token']))
        {
            $expires = strtotime($row['expires']);

            if (time() > $expires) {
                clearAuthCookie();
                header('Location: login.php');
                exit;
            }

            // SEC-04: Rotate remember-me token on each automatic login
            $new_series_id = bin2hex(random_bytes(16));
            $new_remember_token = bin2hex(random_bytes(32));
            $encrypted_remember_token = password_hash($new_remember_token, PASSWORD_DEFAULT);
            $expiry_time = date('Y-m-d H:i:s', strtotime(' + 30 days'));
            $expires = strtotime($expiry_time);

            $isSecure = isHttpsRequest();
            $cookieOptions = [
                'expires' => $expires,
                'path' => '/',
                'secure' => $isSecure,
                'httponly' => true,
                'samesite' => 'Lax'
            ];

            setcookie('series_id', $new_series_id, $cookieOptions);
            setcookie('remember_token', $new_remember_token, $cookieOptions);

            $db->where('id', (int)$row['id']);
            $db->update('users', [
                'series_id' => $new_series_id,
                'remember_token' => $encrypted_remember_token,
                'expires' => $expiry_time
            ]);

            $mustChangePassword = !empty($row['must_change_password']);
            withSessionWrite(function () use ($row, $mustChangePassword) {
                session_regenerate_id(true);
                $_SESSION['user_logged_in'] = TRUE;
                $_SESSION['user_id'] = (int)$row['id'];
                $_SESSION['type'] = $row['type'];
                $_SESSION['session_version'] = (int)($row['session_version'] ?? 1);
                if ($mustChangePassword) {
                    $_SESSION['must_change_password'] = true;
                }
            });

			if ($mustChangePassword) {
				header('Location: change_password.php');
				exit;
			}

			header('Location: index.php');
			exit;
		}
		else
		{
			clearAuthCookie();
			header('Location: login.php');
			exit;
		}
	}
	else
	{
		clearAuthCookie();
		header('Location: login.php');
		exit;
	}
}
getCsrfToken();
$loginFlash = consumeFlashMessages(['login_failure']);
$loginFailureMessage = $loginFlash['login_failure'] ?? null;
releaseSessionLock();
$pageTitle = 'Login';
?>

<!DOCTYPE html>
<html lang="en">
<head>
<?php include './includes/head.php'; ?>
</head>

<body class="login-page" style="min-height: 512.391px;">
<a class="sr-only sr-only-focusable skip-link" href="#main-content">Skip to main content</a>
<main id="main-content" tabindex="-1">
    <div class="login-box">
  <div class="login-logo">
    <img src="dist/img/DynamicQRCode_Original.png" style="width: 95%; height: 95%" alt="QR Code Generator">
  </div>
  
  <div class="card">
    <div class="card-body login-card-body">
      <h1 class="login-box-msg h5 font-weight-normal">Sign in to start your session</h1>

      <form method="POST" action="authenticate.php">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(getCsrfToken(), ENT_QUOTES, 'UTF-8'); ?>">
        <div class="form-group mb-3">
          <label for="login_username">Username</label>
          <div class="input-group">
            <input type="text" id="login_username" name="username" class="form-control" placeholder="Username" required="required" autocomplete="username">
            <div class="input-group-append">
              <div class="input-group-text">
                <span class="fa fa-user" aria-hidden="true"></span>
              </div>
            </div>
          </div>
        </div>
        <div class="form-group mb-3">
          <label for="login_password">Password</label>
          <div class="input-group">
            <input type="password" id="login_password" name="password" class="form-control" placeholder="Password" required="required" autocomplete="current-password">
            <div class="input-group-append">
              <div class="input-group-text">
                <span class="fas fa-lock" aria-hidden="true"></span>
              </div>
            </div>
          </div>
        </div>
        <div class="row">
          <div class="col-8">
            <div class="icheck-primary">
              <input name="remember" type="checkbox" id="remember">
              <label for="remember">
                Remember Me
              </label>
            </div>
          </div>
          <!-- /.col -->
          
          <div class="col-4">
            <button type="submit" class="btn btn-primary btn-block">Sign In</button>
          </div>
          <!-- /.col -->
        </div>
        
      </form>
      
      <?php if ($loginFailureMessage !== null): ?>
          <br>
          <div class="text-center mb-3">
              <div class="card-body p-0">
                <?php
                echo renderAlert('danger', $loginFailureMessage, ['dismissible' => true]);
                ?>
              </div>
          </div>
      <?php endif; ?>
      
      
    </div>
    <!-- /.login-card-body -->
  </div>
</div>
<!-- /.login-box -->
</main>

<!-- jQuery (SEC-18) -->
<script src="plugins/jquery/jquery.min.js"></script>
<!-- Bootstrap 4 -->
<script src="plugins/bootstrap/js/bootstrap.bundle.min.js"></script>
<!-- AdminLTE App -->
<script src="dist/js/adminlte.min.js"></script>

</body>
</html>

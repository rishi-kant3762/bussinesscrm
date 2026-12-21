<?php
require __DIR__ . '/includes/bootstrap.php';
require ROOT . '/includes/auth_layout.php';
if ($auth->check()) redirect('dashboard.php');

$error = null;
$email = '';
if (is_post()) {
    csrf_verify();
    $email = post('email');
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $error = 'Enter a valid email and password.';
    } elseif (($error = $auth->attempt($email, $password)) === null) {
        redirect('dashboard.php');
    }
}
$flash = $_SESSION['flash']['message'] ?? null;
unset($_SESSION['flash']);
auth_page_start('Sign in to CRM', $error, $flash); ?>
<form method="post">
  <?= csrf_field() ?>
  <label class="form-label" for="email">Email</label>
  <input class="form-control mb-3" type="email" id="email" name="email" value="<?= e($email) ?>" required autofocus autocomplete="username">
  <label class="form-label" for="password">Password</label>
  <input class="form-control mb-2" type="password" id="password" name="password" required autocomplete="current-password">
  <div class="text-end mb-3"><a href="<?= url('auth/forgot_password.php') ?>">Forgot password?</a></div>
  <button class="btn btn-primary w-100">Sign in</button>
</form>
<?php auth_page_end();

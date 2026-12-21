<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require ROOT . '/includes/auth_layout.php';

$token = is_string($_GET['token'] ?? null) ? $_GET['token'] : '';
$s = $db->prepare("SELECT id FROM users WHERE reset_token_hash = ? AND reset_expires_at > ? AND status = 'active' AND deleted_at IS NULL");
$s->execute([hash('sha256', $token), date('Y-m-d H:i:s')]);
$userId = $s->fetchColumn();
$error = $userId ? null : 'This reset link is invalid or has expired.';

if ($userId && is_post()) {
  csrf_verify();
  $password = (string) ($_POST['password'] ?? '');
  if (!($error = password_problem($password, (string) ($_POST['confirm'] ?? '')))) {
    $db->prepare('UPDATE users SET password_hash = ?, reset_token_hash = NULL, reset_expires_at = NULL,
                      must_change_password = 0, session_version = session_version + 1 WHERE id = ?')
      ->execute([password_hash($password, PASSWORD_DEFAULT), $userId]);
    log_activity($db, (int) $userId, 'password_reset', 'Password reset by email link');
    flash('success', 'Password updated. Please sign in.');
    redirect('login.php');
  }
}
auth_page_start('Set a new password', $error); ?>
<?php if ($userId): ?>
  <form method="post">
    <?= csrf_field() ?>
    <label class="form-label" for="password">New password</label>
    <input class="form-control mb-3" type="password" id="password" name="password" minlength="8" required autocomplete="new-password">
    <label class="form-label" for="confirm">Confirm password</label>
    <input class="form-control mb-3" type="password" id="confirm" name="confirm" minlength="8" required autocomplete="new-password">
    <button class="btn btn-primary w-100">Update password</button>
  </form>
<?php else: ?>
  <a href="<?= url('auth/forgot_password.php') ?>">Request a new link</a>
<?php endif; ?>
<?php auth_page_end();

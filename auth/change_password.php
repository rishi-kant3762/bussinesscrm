<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$auth->require(null, true);

$error = null;
if (is_post()) {
  csrf_verify();
  $current = (string) ($_POST['current'] ?? '');
  $password = (string) ($_POST['password'] ?? '');
  if (!password_verify($current, $auth->user()['password_hash'])) {
    $error = 'Current password is incorrect.';
  } elseif ($password === $current) {
    $error = 'New password must be different.';
  } elseif (!($error = password_problem($password, (string) ($_POST['confirm'] ?? '')))) {
    // session_version bump signs out every other device
    $db->prepare('UPDATE users SET password_hash = ?, must_change_password = 0, session_version = session_version + 1 WHERE id = ?')
      ->execute([password_hash($password, PASSWORD_DEFAULT), $auth->id()]);
    session_regenerate_id(true);
    $_SESSION['ver'] = $auth->user()['session_version'] + 1;
    log_activity($db, $auth->id(), 'password_change', 'Changed password');
    flash('success', 'Password changed successfully.');
    redirect('dashboard.php');
  }
}
$pageTitle = 'Change password';
require ROOT . '/includes/header.php'; ?>
<div class="panel" style="max-width:480px">
  <?php if ($auth->user()['must_change_password']): ?><div class="alert alert-warning">Set your own password before using the CRM.</div><?php endif; ?>
  <?php if ($error): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>
  <form method="post">
    <?= csrf_field() ?>
    <?php foreach (['current' => 'Current password', 'password' => 'New password', 'confirm' => 'Confirm new password'] as $n => $l): ?>
      <label class="form-label" for="<?= $n ?>"><?= $l ?></label>
      <input class="form-control mb-3" type="password" id="<?= $n ?>" name="<?= $n ?>" required>
    <?php endforeach; ?>
    <p class="text-secondary small">Minimum 8 characters with a capital letter, a small letter and a number.</p>
    <button class="btn btn-primary">Change password</button>
  </form>
</div>
<?php require ROOT . '/includes/footer.php';

<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$auth->require();
$me = $auth->user();

$error = null;
$name = $me['full_name'];
$mobile = (string) $me['mobile'];
if (is_post()) {
    csrf_verify();
    $name = post('full_name');
    $mobile = post('mobile');
    if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
        $error = 'Name must be 2 to 100 characters.';
    } elseif ($mobile !== '' && !preg_match('/^\+?[0-9 \-]{7,20}$/', $mobile)) {
        $error = 'Enter a valid mobile number.';
    } else {
        try {
            $db->prepare('UPDATE users SET full_name = ?, mobile = ? WHERE id = ?')->execute([$name, $mobile ?: null, $auth->id()]);
            log_activity($db, $auth->id(), 'profile_update', 'Updated profile');
            flash('success', 'Profile saved.');
            redirect('auth/profile.php');
        } catch (PDOException $ex) {
            if ($ex->getCode() !== '23000') throw $ex;
            $error = 'That mobile number is already used by another account.';
        }
    }
}
$pageTitle = 'My profile';
require ROOT . '/includes/header.php'; ?>
<div class="panel" style="max-width:560px">
    <?php if ($error): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>
    <form method="post">
        <?= csrf_field() ?>
        <label class="form-label" for="full_name">Full name</label>
        <input class="form-control mb-3" id="full_name" name="full_name" value="<?= e($name) ?>" maxlength="100" required>
        <label class="form-label" for="mobile">Mobile number</label>
        <input class="form-control mb-3" id="mobile" name="mobile" value="<?= e($mobile) ?>" maxlength="20">
        <label class="form-label">Email (login ID)</label>
        <input class="form-control mb-3" value="<?= e($me['email']) ?>" disabled>
        <label class="form-label">Role</label>
        <input class="form-control mb-3" value="<?= e($me['role_name']) ?>" disabled>
        <button class="btn btn-primary">Save profile</button>
    </form>
</div>
<?php require ROOT . '/includes/footer.php';

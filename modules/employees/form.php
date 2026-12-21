<?php
require __DIR__ . '/_init.php';
$id = (int) ($_GET['id'] ?? 0);
$auth->require($id ? 'employees.edit' : 'employees.create');
$emp = null;
if ($id && !($emp = $employees->find($id))) { flash('error', 'Employee not found.'); redirect('modules/employees/index.php'); }
$self = $emp && (int) $emp['id'] === $auth->id();

$data = $emp ?? ['role_id' => '', 'status' => 'active'];
$errors = [];
if (is_post()) {
    csrf_verify();
    [$data, $errors] = $employees->validate($_POST, $emp);
    if (!$errors) {
        if ($emp) $employees->update($emp, $data); else $id = $employees->create($data);
        flash('success', $emp ? 'Employee updated.' : 'Employee added. They must change the password at first login.');
        redirect('modules/employees/view.php?id=' . $id);
    }
}
$roles = $employees->roles();
if ($emp && !isset($roles[$emp['role_id']])) $roles[$emp['role_id']] = $emp['role_name'];
$err = fn(string $k) => isset($errors[$k]) ? '<div class="invalid-feedback d-block">' . e($errors[$k]) . '</div>' : '';
$field = fn(string $k, string $label, string $type = 'text', bool $wide = false) =>
    '<div class="' . ($wide ? 'col-12' : 'col-md-6') . '"><label class="form-label" for="' . $k . '">' . $label . '</label><input class="form-control' . (isset($errors[$k]) ? ' is-invalid' : '')
    . '" id="' . $k . '" name="' . $k . '" type="' . $type . '" value="' . ($type === 'password' ? '' : e($data[$k] ?? '')) . '" autocomplete="' . ($type === 'password' ? 'new-password' : 'off') . '">' . $err($k) . '</div>';

$pageTitle = $emp ? 'Edit Employee' : 'Add Employee';
require ROOT . '/includes/header.php'; ?>
<form method="post" class="panel" style="max-width:820px" novalidate>
  <?= csrf_field() ?>
  <?php if ($errors): ?><div class="alert alert-danger" role="alert">Please correct the highlighted fields.</div><?php endif; ?>
  <div class="row g-3 mb-3">
    <?= $field('full_name', 'Full name') ?><?= $field('email', 'Email (login ID)', 'email') ?>
    <?= $field('mobile', 'Mobile number') ?><?= $field('department', 'Department') ?><?= $field('designation', 'Designation') ?>
    <div class="col-md-3"><label class="form-label" for="role_id">Role</label>
      <select class="form-select<?= isset($errors['role_id']) ? ' is-invalid' : '' ?>" id="role_id" name="role_id" <?= $self ? 'disabled' : '' ?>>
        <option value="">— Select —</option>
        <?php foreach ($roles as $v => $l): ?><option value="<?= $v ?>" <?= (string) $data['role_id'] === (string) $v ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select><?= $err('role_id') ?></div>
    <div class="col-md-3"><label class="form-label" for="status">Status</label>
      <select class="form-select" id="status" name="status" <?= $self ? 'disabled' : '' ?>>
        <?php foreach (['active' => 'Active', 'inactive' => 'Inactive'] as $v => $l): ?><option value="<?= $v ?>" <?= $data['status'] === $v ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select><?= $err('status') ?></div>
    <?php if ($self): ?>
      <div class="col-12"><p class="text-secondary mb-0">You cannot change your own role or status. Use <a href="<?= url('auth/change_password.php') ?>">Change password</a> for your password.</p></div>
    <?php else: ?>
      <?= $field('password', $emp ? 'New password (leave blank to keep)' : 'Temporary password', 'password') ?>
      <?= $field('confirm', 'Confirm password', 'password') ?>
      <div class="col-12"><p class="text-secondary small mb-0">The employee must set their own password at first login. Minimum 8 characters with a capital letter, a small letter and a number.</p></div>
    <?php endif; ?>
  </div>
  <button class="btn btn-primary">Save Employee</button>
  <a class="btn btn-light" href="<?= url($emp ? 'modules/employees/view.php?id=' . $id : 'modules/employees/index.php') ?>">Cancel</a>
</form>
<?php require ROOT . '/includes/footer.php';

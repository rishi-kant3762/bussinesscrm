<?php
require __DIR__ . '/_init.php';
$id = (int) ($_GET['id'] ?? 0);
$auth->require($id ? 'customers.edit' : 'customers.create');
$customer = null;
if ($id && !($customer = $customers->find($id))) { flash('error', 'Customer not found.'); redirect('modules/customers/index.php'); }

$data = $customer ?? ['country' => 'India', 'assigned_to' => $auth->id()];
$errors = [];
if (is_post()) {
    csrf_verify();
    [$data, $errors, $restore] = $customers->validate($_POST, $customer);
    if (!$errors) {
        if ($customer) $customers->update($id, $data);
        elseif ($restore) { $customers->restore($restore); $customers->update($id = $restore, $data); }
        else $id = $customers->create($data);
        flash('success', 'Customer saved.');
        redirect('modules/customers/view.php?id=' . $id);
    }
}
$users = active_users($db);
if ($customer && $customer['assigned_to'] && !isset($users[$customer['assigned_to']])) $users[$customer['assigned_to']] = $customer['assigned_name'] . ' (inactive)';

$pageTitle = $customer ? 'Edit Customer' : 'Add Customer';
require ROOT . '/includes/header.php'; ?>
<form method="post" class="panel" novalidate>
  <?= csrf_field() ?>
  <?php if ($errors): ?><div class="alert alert-danger" role="alert">Please correct the highlighted fields.</div><?php endif; ?>
  <div class="row g-3 mb-3">
    <?php foreach (CustomerService::FIELDS as $f => $label):
        if ($f === 'assigned_to' && !$auth->can('records.view_all')) continue;
        $val = (string) ($data[$f] ?? ''); $bad = isset($errors[$f]) ? ' is-invalid' : ''; ?>
      <div class="<?= in_array($f, ['address', 'notes'], true) ? 'col-12' : 'col-md-6 col-xl-4' ?>">
        <label class="form-label" for="<?= $f ?>"><?= $label ?></label>
        <?php if ($f === 'assigned_to'): ?>
          <select class="form-select<?= $bad ?>" id="<?= $f ?>" name="<?= $f ?>"><option value="">— Select —</option>
            <?php foreach ($users as $v => $l): ?><option value="<?= $v ?>" <?= $val === (string) $v ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
        <?php elseif (in_array($f, ['address', 'notes'], true)): ?>
          <textarea class="form-control<?= $bad ?>" id="<?= $f ?>" name="<?= $f ?>" rows="3"><?= e($val) ?></textarea>
        <?php else: ?>
          <input class="form-control<?= $bad ?>" id="<?= $f ?>" name="<?= $f ?>" value="<?= e($val) ?>">
        <?php endif; ?>
        <?php if ($bad): ?><div class="invalid-feedback d-block"><?= e($errors[$f]) ?></div><?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
  <button class="btn btn-primary">Save Customer</button>
  <a class="btn btn-light" href="<?= url($customer ? 'modules/customers/view.php?id=' . $id : 'modules/customers/index.php') ?>">Cancel</a>
</form>
<?php require ROOT . '/includes/footer.php';

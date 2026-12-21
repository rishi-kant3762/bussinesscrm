<?php
require __DIR__ . '/_init.php';
$auth->require('customers.view');

if (is_post() && post('action') === 'delete') {
    $auth->require('customers.delete');
    csrf_verify();
    $ok = $customers->delete((int) post('id'));
    flash($ok ? 'success' : 'error', $ok ? 'Customer deleted.' : 'Customer not found.');
    redirect('modules/customers/index.php');
}
$from = 'FROM customers c LEFT JOIN users u ON u.id = c.assigned_to WHERE c.deleted_at IS NULL' . own_sql($auth, 'c.assigned_to');
$args = [];
if (($q = query_string('q')) !== '') {
    $from .= ' AND (c.full_name LIKE ? OR c.company_name LIKE ? OR c.phone LIKE ? OR c.email LIKE ? OR c.city LIKE ?)';
    $args = array_fill(0, 5, like($q));
}
if (($emp = query_string('employee')) !== '' && $auth->can('records.view_all')) { $from .= ' AND c.assigned_to = ?'; $args[] = $emp; }
$p = paginate($db, 'c.*, u.full_name assigned_name', $from, $args, 'c.id DESC');

$pageTitle = 'Customers';
require ROOT . '/includes/header.php'; ?>
<?php if ($auth->can('customers.create')): ?><a class="btn btn-primary mb-3" href="<?= url('modules/customers/form.php') ?>"><i class="bi bi-plus-lg me-1"></i>Add Customer</a><?php endif; ?>
<div class="panel">
  <form class="row g-2 mb-3">
    <div class="col-sm-5"><input class="form-control" name="q" value="<?= e($q) ?>" placeholder="Search name, company, phone, email, city"></div>
    <?php if ($auth->can('records.view_all')): ?>
    <div class="col-sm-3"><select class="form-select" name="employee" aria-label="Employee"><option value="">All employees</option>
      <?php foreach (active_users($db) as $v => $l): ?><option value="<?= $v ?>" <?= $emp === (string) $v ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <?php endif; ?>
    <div class="col-auto"><button class="btn btn-primary">Filter</button> <a class="btn btn-light" href="<?= url('modules/customers/index.php') ?>">Reset</a></div>
  </form>
  <?php if (!$p['rows']): ?><div class="empty"><i class="bi bi-people"></i>No customers found.</div><?php else: ?>
  <div class="table-responsive"><table class="table table-hover align-middle">
    <thead><tr><th>Customer</th><th>Contact</th><th>City</th><th>Assigned</th><th>Since</th><th>Actions</th></tr></thead><tbody>
    <?php foreach ($p['rows'] as $c): $link = url('modules/customers/view.php?id=' . $c['id']); ?>
      <tr><td><a class="fw-semibold text-decoration-none d-block" href="<?= $link ?>"><?= e($c['full_name']) ?></a><small class="text-secondary"><?= e($c['company_name']) ?></small></td>
        <td><?= e($c['phone']) ?><small class="d-block text-secondary"><?= e($c['email']) ?></small></td>
        <td><?= e($c['city']) ?></td><td><?= e($c['assigned_name'] ?? 'Unassigned') ?></td>
        <td class="text-nowrap"><?= e(date('d M Y', strtotime($c['created_at']))) ?></td>
        <td class="text-nowrap"><a class="btn btn-sm btn-light" href="<?= $link ?>" title="View"><i class="bi bi-eye"></i></a>
          <?php if ($auth->can('customers.edit')): ?><a class="btn btn-sm btn-light" href="<?= url('modules/customers/form.php?id=' . $c['id']) ?>" title="Edit"><i class="bi bi-pencil"></i></a><?php endif; ?>
          <?php if ($auth->can('customers.delete')) action_button('delete', (int) $c['id'], 'trash', 'Delete', 'Delete this customer?', 'btn-light text-danger'); ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php pager($p); endif; ?>
</div>
<?php require ROOT . '/includes/footer.php';

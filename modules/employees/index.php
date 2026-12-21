<?php
require __DIR__ . '/_init.php';
$auth->require('employees.view');

if (is_post()) {
    csrf_verify();
    $action = post('action');
    $id = (int) post('id');
    if ($action === 'delete') { $auth->require('employees.delete'); $err = $employees->delete($id); $ok = 'Employee removed.'; }
    else { $auth->require('employees.edit'); $err = $employees->setStatus($id, $action === 'deactivate' ? 'inactive' : 'active'); $ok = 'Employee updated.'; }
    flash($err ? 'error' : 'success', $err ?? $ok);
    redirect('modules/employees/index.php');
}
$from = 'FROM users u JOIN roles r ON r.id = u.role_id WHERE u.deleted_at IS NULL';
$args = [];
if ($auth->user()['role_slug'] !== 'admin') $from .= " AND r.slug <> 'admin'";
if (($q = query_string('q')) !== '') {
    $from .= ' AND (u.full_name LIKE ? OR u.email LIKE ? OR u.mobile LIKE ? OR u.department LIKE ? OR u.designation LIKE ?)';
    $args = array_fill(0, 5, like($q));
}
if (($role = query_string('role')) !== '') { $from .= ' AND u.role_id = ?'; $args[] = $role; }
if (in_array($status = query_string('status'), ['active', 'inactive'], true)) { $from .= ' AND u.status = ?'; $args[] = $status; }
$p = paginate($db, "u.*, r.name role_name,
    (SELECT COUNT(*) FROM leads l WHERE l.assigned_to = u.id AND l.deleted_at IS NULL) leads_count,
    (SELECT COUNT(*) FROM tasks t WHERE t.assigned_to = u.id AND t.deleted_at IS NULL AND t.status IN ('pending','in_progress')) open_tasks,
    (SELECT COALESCE(SUM(d.value),0) FROM deals d WHERE d.assigned_to = u.id AND d.deleted_at IS NULL AND d.stage = 'won') won_value",
    $from, $args, 'u.status, u.full_name');
$currency = setting($db, 'currency_symbol', '₹');

$pageTitle = 'Employees';
require ROOT . '/includes/header.php'; ?>
<?php if ($auth->can('employees.create')): ?><a class="btn btn-primary mb-3" href="<?= url('modules/employees/form.php') ?>"><i class="bi bi-plus-lg me-1"></i>Add Employee</a><?php endif; ?>
<div class="panel">
  <form class="row g-2 mb-3">
    <div class="col-md-4"><input class="form-control" name="q" value="<?= e($q) ?>" placeholder="Search name, email, mobile, department"></div>
    <div class="col-6 col-md-3"><select class="form-select" name="role" aria-label="Role"><option value="">All roles</option>
      <?php foreach ($employees->roles() as $v => $l): ?><option value="<?= $v ?>" <?= $role === (string) $v ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-2"><select class="form-select" name="status" aria-label="Status"><option value="">Any status</option>
      <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active</option><option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Inactive</option></select></div>
    <div class="col-auto"><button class="btn btn-primary">Filter</button> <a class="btn btn-light" href="<?= url('modules/employees/index.php') ?>">Reset</a></div>
  </form>
  <?php if (!$p['rows']): ?><div class="empty"><i class="bi bi-person-badge"></i>No employees found.</div><?php else: ?>
  <div class="table-responsive"><table class="table table-hover align-middle">
    <thead><tr><th>Employee</th><th>Role</th><th>Department</th><th>Leads</th><th>Open tasks</th><th>Won deals</th><th>Status</th><th>Actions</th></tr></thead><tbody>
    <?php foreach ($p['rows'] as $u): $link = url('modules/employees/view.php?id=' . $u['id']); $self = (int) $u['id'] === $auth->id(); ?>
      <tr><td><a class="fw-semibold text-decoration-none d-block" href="<?= $link ?>"><?= e($u['full_name']) ?></a><small class="text-secondary"><?= e($u['email']) ?></small></td>
        <td><?= e($u['role_name']) ?></td><td><?= e(implode(' · ', array_filter([$u['department'], $u['designation']]))) ?: '—' ?></td>
        <td><?= (int) $u['leads_count'] ?></td><td><?= (int) $u['open_tasks'] ?></td><td><?= e($currency . number_format((float) $u['won_value'], 2)) ?></td>
        <td><span class="badge <?= $u['status'] === 'active' ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= ucfirst($u['status']) ?></span></td>
        <td class="text-nowrap"><a class="btn btn-sm btn-light" href="<?= $link ?>" title="Profile"><i class="bi bi-eye"></i></a>
          <?php if ($auth->can('employees.edit')): ?>
            <a class="btn btn-sm btn-light" href="<?= url('modules/employees/form.php?id=' . $u['id']) ?>" title="Edit"><i class="bi bi-pencil"></i></a>
            <?php if (!$self) { if ($u['status'] === 'active') action_button('deactivate', (int) $u['id'], 'person-dash', 'Deactivate', 'Deactivate this employee? They will be signed out.', 'btn-light');
                                else action_button('activate', (int) $u['id'], 'person-check', 'Activate', '', 'btn-light text-success'); } ?>
          <?php endif; ?>
          <?php if ($auth->can('employees.delete') && !$self) action_button('delete', (int) $u['id'], 'trash', 'Delete', 'Remove this employee? Their leads and tasks stay assigned until you reassign them.', 'btn-light text-danger'); ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php pager($p); endif; ?>
</div>
<?php require ROOT . '/includes/footer.php';

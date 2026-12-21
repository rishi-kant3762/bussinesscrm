<?php
require __DIR__ . '/_init.php';
$auth->require('followups.view');

if (is_post()) {
    csrf_verify();
    $action = post('action');
    $auth->require($action === 'delete' ? 'followups.delete' : 'followups.edit');
    $sql = $action === 'delete' ? 'UPDATE followups SET deleted_at = NOW()' : "UPDATE followups SET status = 'completed'";
    $s = $db->prepare("$sql WHERE id = ? AND deleted_at IS NULL" . own_sql($auth, 'assigned_to'));
    $s->execute([(int) post('id')]);
    if ($s->rowCount()) {
        log_activity($db, $auth->id(), 'followup_' . $action, $action === 'delete' ? 'Follow-up deleted' : 'Follow-up completed');
        flash('success', $action === 'delete' ? 'Follow-up deleted.' : 'Marked as completed.');
    }
    redirect('modules/followups/index.php' . ($_GET ? '?' . http_build_query($_GET) : ''));
}
$base = 'FROM followups f LEFT JOIN leads l ON l.id = f.lead_id LEFT JOIN customers c ON c.id = f.customer_id
         LEFT JOIN users u ON u.id = f.assigned_to WHERE f.deleted_at IS NULL' . own_sql($auth, 'f.assigned_to');
$tabs = [
    'pending'   => ['Pending', " AND f.status = 'pending' AND f.followup_at >= NOW()", 'f.followup_at ASC'],
    'today'     => ['Today', " AND f.status = 'pending' AND DATE(f.followup_at) = CURDATE()", 'f.followup_at ASC'],
    'overdue'   => ['Overdue', " AND f.status = 'pending' AND f.followup_at < NOW()", 'f.followup_at ASC'],
    'completed' => ['Completed', " AND f.status = 'completed'", 'f.followup_at DESC'],
    'all'       => ['All', '', 'f.followup_at DESC'],
];
$tab = isset($tabs[query_string('tab')]) ? query_string('tab') : 'pending';
$from = $base . $tabs[$tab][1];
$args = [];
if (($q = query_string('q')) !== '') {
    $from .= ' AND (l.full_name LIKE ? OR c.full_name LIKE ? OR l.phone LIKE ? OR c.phone LIKE ? OR f.call_notes LIKE ? OR f.meeting_notes LIKE ?)';
    $args = array_fill(0, 6, like($q));
}
if (($emp = query_string('employee')) !== '' && $auth->can('records.view_all')) { $from .= ' AND f.assigned_to = ?'; $args[] = $emp; }
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date = query_string('date'))) { $from .= ' AND DATE(f.followup_at) = ?'; $args[] = $date; }
$p = paginate($db, 'f.*, COALESCE(c.full_name, l.full_name) person, COALESCE(c.phone, l.phone) phone, u.full_name assigned_name', $from, $args, $tabs[$tab][2]);

$pageTitle = 'Follow-ups';
require ROOT . '/includes/header.php'; ?>
<?php if ($auth->can('followups.create')): ?><a class="btn btn-primary mb-3" href="<?= url('modules/followups/form.php') ?>"><i class="bi bi-plus-lg me-1"></i>Add Follow-up</a><?php endif; ?>
<ul class="nav nav-pills gap-1 mb-3">
  <?php foreach ($tabs as $key => [$label, $cond]): $n = (int) $db->query("SELECT COUNT(*) $base$cond")->fetchColumn(); ?>
    <li class="nav-item-tab"><a class="nav-link <?= $tab === $key ? 'active' : '' ?>" href="?tab=<?= $key ?>"><?= $label ?> <span class="badge text-bg-light"><?= $n ?></span></a></li>
  <?php endforeach; ?>
</ul>
<div class="panel">
  <form class="row g-2 mb-3"><input type="hidden" name="tab" value="<?= e($tab) ?>">
    <div class="col-sm-4"><input class="form-control" name="q" value="<?= e($q) ?>" placeholder="Search name, phone, notes"></div>
    <div class="col-sm-3"><input class="form-control" type="date" name="date" value="<?= e($date) ?>" aria-label="Date"></div>
    <?php if ($auth->can('records.view_all')): ?>
    <div class="col-sm-3"><select class="form-select" name="employee" aria-label="Employee"><option value="">All employees</option>
      <?php foreach (active_users($db) as $v => $l): ?><option value="<?= $v ?>" <?= $emp === (string) $v ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <?php endif; ?>
    <div class="col-auto"><button class="btn btn-primary">Filter</button> <a class="btn btn-light" href="?tab=<?= e($tab) ?>">Reset</a></div>
  </form>
  <?php if (!$p['rows']): ?><div class="empty"><i class="bi bi-telephone"></i>No follow-ups here.</div><?php else: ?>
  <div class="table-responsive"><table class="table table-hover align-middle">
    <thead><tr><th>When</th><th>Lead / Customer</th><th>Notes</th><th>Next</th><th>Assigned</th><th>Status</th><th>Actions</th></tr></thead><tbody>
    <?php foreach ($p['rows'] as $f):
        $link = $f['customer_id'] ? ($auth->can('customers.view') ? 'modules/customers/view.php?id=' . $f['customer_id'] : null)
                                  : ($auth->can('leads.view') ? 'modules/leads/view.php?id=' . $f['lead_id'] : null); ?>
      <tr><td class="text-nowrap"><?= e(date('d M Y, h:i A', strtotime($f['followup_at']))) ?></td>
        <td><?php if ($link): ?><a class="fw-semibold" href="<?= url($link) ?>"><?= e($f['person']) ?></a><?php else: ?><?= e($f['person']) ?><?php endif; ?><small class="d-block text-secondary"><?= e($f['phone']) ?></small></td>
        <td class="notes-cell"><?= $f['call_notes'] ? '<small class="d-block">Call: ' . e($f['call_notes']) . '</small>' : '' ?><?= $f['meeting_notes'] ? '<small class="d-block">Meeting: ' . e($f['meeting_notes']) . '</small>' : '' ?></td>
        <td class="text-nowrap"><?= $f['next_followup_at'] ? e(date('d M, h:i A', strtotime($f['next_followup_at']))) : '—' ?></td>
        <td><?= e($f['assigned_name'] ?? 'Unassigned') ?></td><td><?= followup_badge($f) ?></td>
        <td class="text-nowrap">
          <?php if ($auth->can('followups.edit')): ?>
            <?php if ($f['status'] === 'pending') action_button('complete', (int) $f['id'], 'check-lg', 'Mark completed', '', 'btn-light text-success'); ?>
            <a class="btn btn-sm btn-light" href="<?= url('modules/followups/form.php?id=' . $f['id']) ?>" title="Edit"><i class="bi bi-pencil"></i></a>
          <?php endif; ?>
          <?php if ($auth->can('followups.delete')) action_button('delete', (int) $f['id'], 'trash', 'Delete', 'Delete this follow-up?', 'btn-light text-danger'); ?>
        </td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php pager($p); endif; ?>
</div>
<?php require ROOT . '/includes/footer.php';

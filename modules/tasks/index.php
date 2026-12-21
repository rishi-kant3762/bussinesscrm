<?php
require __DIR__ . '/_init.php';
$auth->require('tasks.view');

if (is_post() && post('action') === 'delete') {
    $auth->require('tasks.delete');
    csrf_verify();
    $s = $db->prepare('UPDATE tasks SET deleted_at = NOW() WHERE id = ? AND deleted_at IS NULL' . own_sql($auth, 'assigned_to'));
    $s->execute([(int) post('id')]);
    if ($s->rowCount()) { log_activity($db, $auth->id(), 'task_delete', 'Task deleted'); flash('success', 'Task deleted.'); }
    redirect('modules/tasks/index.php');
}
$statuses = ['pending' => 'Pending', 'in_progress' => 'In Progress', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];
$from = 'FROM tasks t LEFT JOIN users u ON u.id = t.assigned_to WHERE t.deleted_at IS NULL' . own_sql($auth, 't.assigned_to');
$args = [];
if (($q = query_string('q')) !== '') { $from .= ' AND (t.title LIKE ? OR t.description LIKE ?)'; $args = [like($q), like($q)]; }
foreach (['status', 'priority'] as $k) if (($v = query_string($k)) !== '') { $from .= " AND t.$k = ?"; $args[] = $v; }
if (($emp = query_string('employee')) !== '' && $auth->can('records.view_all')) { $from .= ' AND t.assigned_to = ?'; $args[] = $emp; }
if (($due = query_string('due')) === 'today') $from .= " AND t.due_date = CURDATE() AND t.status IN ('pending','in_progress')";
if ($due === 'overdue') $from .= " AND t.due_date < CURDATE() AND t.status IN ('pending','in_progress')";
$p = paginate($db, 't.*, u.full_name assigned_name', $from, $args, "FIELD(t.status,'pending','in_progress','completed','cancelled'), t.due_date, t.id DESC");

$pageTitle = 'Tasks';
require ROOT . '/includes/header.php';
$select = function (string $name, string $all, array $options) { ?>
  <div class="col-6 col-md-2"><select class="form-select" name="<?= $name ?>" aria-label="<?= $all ?>"><option value=""><?= $all ?></option>
    <?php foreach ($options as $v => $l): ?><option value="<?= e($v) ?>" <?= query_string($name) === (string) $v ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
<?php }; ?>
<?php if ($auth->can('tasks.create')): ?><a class="btn btn-primary mb-3" href="<?= url('modules/tasks/form.php') ?>"><i class="bi bi-plus-lg me-1"></i>Create Task</a><?php endif; ?>
<div class="panel">
  <form class="row g-2 mb-3">
    <div class="col-md-3"><input class="form-control" name="q" value="<?= e($q) ?>" placeholder="Search tasks"></div>
    <?php $select('status', 'All statuses', $statuses); $select('priority', 'All priorities', ['low' => 'Low', 'medium' => 'Medium', 'high' => 'High']);
    $select('due', 'Any due date', ['today' => 'Due today', 'overdue' => 'Overdue']);
    if ($auth->can('records.view_all')) $select('employee', 'All employees', active_users($db)); ?>
    <div class="col-auto"><button class="btn btn-primary">Filter</button> <a class="btn btn-light" href="<?= url('modules/tasks/index.php') ?>">Reset</a></div>
  </form>
  <?php if (!$p['rows']): ?><div class="empty"><i class="bi bi-check2-square"></i>No tasks found.</div><?php else: ?>
  <div class="table-responsive"><table class="table table-hover align-middle">
    <thead><tr><th>Task</th><th>Priority</th><th>Start</th><th>Due</th><th>Assigned</th><th>Status</th><th>Actions</th></tr></thead><tbody>
    <?php foreach ($p['rows'] as $t): $link = url('modules/tasks/view.php?id=' . $t['id']);
        $late = $t['due_date'] < date('Y-m-d') && in_array($t['status'], ['pending', 'in_progress'], true); ?>
      <tr><td><a class="fw-semibold text-decoration-none" href="<?= $link ?>"><?= e($t['title']) ?></a></td>
        <td><span class="badge <?= ['high' => 'text-bg-danger', 'medium' => 'text-bg-warning', 'low' => 'text-bg-secondary'][$t['priority']] ?>"><?= e($t['priority']) ?></span></td>
        <td class="text-nowrap"><?= $t['start_date'] ? e(date('d M Y', strtotime($t['start_date']))) : '—' ?></td>
        <td class="text-nowrap <?= $late ? 'text-danger fw-semibold' : '' ?>"><?= e(date('d M Y', strtotime($t['due_date']))) ?></td>
        <td><?= e($t['assigned_name'] ?? 'Unassigned') ?></td><td><?= e($statuses[$t['status']]) ?></td>
        <td class="text-nowrap"><a class="btn btn-sm btn-light" href="<?= $link ?>" title="View and comment"><i class="bi bi-eye"></i></a>
          <?php if ($auth->can('tasks.edit')): ?><a class="btn btn-sm btn-light" href="<?= url('modules/tasks/form.php?id=' . $t['id']) ?>" title="Edit"><i class="bi bi-pencil"></i></a><?php endif; ?>
          <?php if ($auth->can('tasks.delete')) action_button('delete', (int) $t['id'], 'trash', 'Delete', 'Delete this task?', 'btn-light text-danger'); ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php pager($p); endif; ?>
</div>
<?php require ROOT . '/includes/footer.php';

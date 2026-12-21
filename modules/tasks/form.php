<?php
require __DIR__ . '/_init.php';
$id = (int) ($_GET['id'] ?? 0);
$auth->require($id ? 'tasks.edit' : 'tasks.create');
$task = null;
if ($id) {
    $s = $db->prepare('SELECT * FROM tasks WHERE id = ? AND deleted_at IS NULL' . own_sql($auth, 'assigned_to'));
    $s->execute([$id]);
    if (!($task = $s->fetch())) { flash('error', 'Task not found.'); redirect('modules/tasks/index.php'); }
}
$users = active_users($db);
$statuses = ['pending' => 'Pending', 'in_progress' => 'In Progress', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];
$priorities = ['low' => 'Low', 'medium' => 'Medium', 'high' => 'High'];
$preAssign = $auth->can('records.view_all') && isset($users[(int) ($_GET['assigned_to'] ?? 0)]) ? (int) $_GET['assigned_to'] : $auth->id();
$data = [];
foreach (['title' => '', 'description' => '', 'priority' => 'medium', 'start_date' => date('Y-m-d'), 'due_date' => '',
          'assigned_to' => $preAssign, 'status' => 'pending'] as $k => $default) $data[$k] = (string) ($task ? $task[$k] : $default);
$errors = [];
if (is_post()) {
    csrf_verify();
    foreach (array_keys($data) as $k) $data[$k] = post($k);
    if (!$auth->can('records.view_all')) $data['assigned_to'] = (string) ($task['assigned_to'] ?? $auth->id());
    $date = fn(string $v) => ($d = DateTime::createFromFormat('Y-m-d', $v)) && $d->format('Y-m-d') === $v;
    if ($data['title'] === '' || mb_strlen($data['title']) > 180) $errors['title'] = 'Title is required (max 180 characters).';
    if (mb_strlen($data['description']) > 5000) $errors['description'] = 'Description is too long.';
    if (!isset($priorities[$data['priority']])) $errors['priority'] = 'Invalid priority.';
    if (!isset($statuses[$data['status']])) $errors['status'] = 'Invalid status.';
    if ($data['start_date'] !== '' && !$date($data['start_date'])) $errors['start_date'] = 'Invalid date.';
    if (!$date($data['due_date'])) $errors['due_date'] = 'Due date is required.';
    elseif ($data['start_date'] !== '' && $data['due_date'] < $data['start_date']) $errors['due_date'] = 'Due date cannot be before the start date.';
    if (!isset($users[$data['assigned_to']]) && $data['assigned_to'] !== (string) ($task['assigned_to'] ?? '')) $errors['assigned_to'] = 'Choose an employee.';
    if (!$errors) {
        $values = array_map(fn($v) => $v === '' ? null : $v, array_values($data));
        $columns = implode(', ', array_keys($data));
        if ($task) {
            $db->prepare('UPDATE tasks SET ' . str_replace(', ', ' = ?, ', $columns) . ' = ? WHERE id = ?')->execute([...$values, $id]);
        } else {
            $db->prepare("INSERT INTO tasks ($columns, created_by) VALUES (?,?,?,?,?,?,?,?)")->execute([...$values, $auth->id()]);
            $id = (int) $db->lastInsertId();
        }
        if ($data['assigned_to'] !== '' && (!$task || (string) $task['assigned_to'] !== $data['assigned_to'])) {
            (new NotificationService($db, $auth))->taskAssigned((int) $data['assigned_to'], $id, $data['title']);
        }
        log_activity($db, $auth->id(), 'task_save', 'Task ' . ($task ? 'updated: ' : 'created: ') . $data['title']);
        flash('success', 'Task saved.');
        redirect('modules/tasks/view.php?id=' . $id);
    }
}
if ($task && $task['assigned_to'] && !isset($users[$task['assigned_to']])) $users[$task['assigned_to']] = 'Inactive employee';
$labels = ['title' => 'Task title', 'description' => 'Description', 'priority' => 'Priority', 'start_date' => 'Start date',
           'due_date' => 'Due date', 'assigned_to' => 'Assigned employee', 'status' => 'Task status'];
if (!$auth->can('records.view_all')) unset($labels['assigned_to']);
$lists = ['priority' => $priorities, 'status' => $statuses, 'assigned_to' => $users];
$pageTitle = $task ? 'Edit Task' : 'Create Task';
require ROOT . '/includes/header.php'; ?>
<form method="post" class="panel" style="max-width:820px" novalidate>
  <?= csrf_field() ?>
  <div class="row g-3 mb-3">
    <?php foreach ($labels as $f => $label): $bad = isset($errors[$f]) ? ' is-invalid' : ''; ?>
      <div class="<?= in_array($f, ['title', 'description'], true) ? 'col-12' : 'col-md-4' ?>">
        <label class="form-label" for="<?= $f ?>"><?= $label ?></label>
        <?php if (isset($lists[$f])): ?>
          <select class="form-select<?= $bad ?>" id="<?= $f ?>" name="<?= $f ?>"><?php foreach ($lists[$f] as $v => $l): ?><option value="<?= e($v) ?>" <?= $data[$f] === (string) $v ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
        <?php elseif ($f === 'description'): ?>
          <textarea class="form-control<?= $bad ?>" id="<?= $f ?>" name="<?= $f ?>" rows="4"><?= e($data[$f]) ?></textarea>
        <?php else: ?>
          <input class="form-control<?= $bad ?>" id="<?= $f ?>" name="<?= $f ?>" value="<?= e($data[$f]) ?>" type="<?= str_ends_with($f, '_date') ? 'date' : 'text' ?>">
        <?php endif; ?>
        <?php if ($bad): ?><div class="invalid-feedback d-block"><?= e($errors[$f]) ?></div><?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
  <button class="btn btn-primary">Save Task</button> <a class="btn btn-light" href="<?= url('modules/tasks/index.php') ?>">Cancel</a>
</form>
<?php require ROOT . '/includes/footer.php';

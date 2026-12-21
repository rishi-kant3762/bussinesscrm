<?php
require __DIR__ . '/_init.php';
$auth->require('tasks.view');
$s = $db->prepare('SELECT t.*, u.full_name assigned_name, cb.full_name creator FROM tasks t LEFT JOIN users u ON u.id = t.assigned_to
                   LEFT JOIN users cb ON cb.id = t.created_by WHERE t.id = ? AND t.deleted_at IS NULL' . own_sql($auth, 't.assigned_to'));
$s->execute([(int) ($_GET['id'] ?? 0)]);
if (!($t = $s->fetch())) { flash('error', 'Task not found.'); redirect('modules/tasks/index.php'); }
$id = (int) $t['id'];
$statuses = ['pending' => 'Pending', 'in_progress' => 'In Progress', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];

if (is_post()) {
    $auth->require('tasks.edit');
    csrf_verify();
    $status = post('status');
    $comment = mb_substr(post('comment'), 0, 250);
    $add = $db->prepare("INSERT INTO activity_logs (user_id, action, entity_type, entity_id, description) VALUES (?,?,'task',?,?)");
    if (isset($statuses[$status]) && $status !== $t['status']) {
        $db->prepare('UPDATE tasks SET status = ? WHERE id = ?')->execute([$status, $id]);
        $add->execute([$auth->id(), 'task_status', $id, mb_substr("Task \"{$t['title']}\" marked {$statuses[$status]}", 0, 255)]);
        flash('success', 'Task updated.');
    }
    if ($comment !== '') { $add->execute([$auth->id(), 'task_comment', $id, $comment]); flash('success', 'Saved.'); }
    redirect('modules/tasks/view.php?id=' . $id);
}
$c = $db->prepare("SELECT a.description, a.created_at, u.full_name FROM activity_logs a LEFT JOIN users u ON u.id = a.user_id
                   WHERE a.entity_type = 'task' AND a.entity_id = ? ORDER BY a.id DESC LIMIT 100");
$c->execute([$id]);
$comments = $c->fetchAll();
$pageTitle = 'Task';
require ROOT . '/includes/header.php'; ?>
<div class="row g-3">
  <div class="col-lg-5"><section class="panel h-100"><h2><?= e($t['title']) ?></h2>
    <p><?= $t['description'] ? nl2br(e($t['description'])) : 'No description.' ?></p>
    <dl class="row mb-3">
      <?php foreach (['Status' => $statuses[$t['status']], 'Priority' => ucfirst($t['priority']), 'Start date' => $t['start_date'] ? date('d M Y', strtotime($t['start_date'])) : '—',
                      'Due date' => date('d M Y', strtotime($t['due_date'])), 'Assigned to' => $t['assigned_name'] ?? 'Unassigned', 'Created by' => $t['creator'] ?? '—'] as $k => $v): ?>
        <dt class="col-5 text-secondary fw-normal"><?= $k ?></dt><dd class="col-7"><?= e($v) ?></dd>
      <?php endforeach; ?>
    </dl>
    <?php if ($auth->can('tasks.edit')): ?><a class="btn btn-outline-secondary" href="<?= url('modules/tasks/form.php?id=' . $id) ?>">Edit task</a><?php endif; ?>
  </section></div>
  <div class="col-lg-7"><section class="panel h-100"><h2>Comments & updates</h2>
    <?php if ($auth->can('tasks.edit')): ?>
    <form method="post" class="mb-3"><?= csrf_field() ?>
      <textarea class="form-control mb-2" name="comment" rows="2" maxlength="250" placeholder="Write a comment (max 250 characters)" aria-label="Comment"></textarea>
      <div class="d-flex gap-2"><select class="form-select w-auto" name="status" aria-label="Status"><?php foreach ($statuses as $v => $l): ?><option value="<?= $v ?>" <?= $t['status'] === $v ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
        <button class="btn btn-primary">Post update</button></div>
    </form>
    <?php endif; ?>
    <?php if (!$comments): ?><div class="empty"><i class="bi bi-chat"></i>No comments yet.</div><?php endif; ?>
    <?php foreach ($comments as $m): ?>
      <div class="list-row"><div class="text-break"><strong><?= nl2br(e($m['description'])) ?></strong><small><?= e($m['full_name']) ?> · <?= e(date('d M Y, h:i A', strtotime($m['created_at']))) ?></small></div></div>
    <?php endforeach; ?>
  </section></div>
</div>
<?php require ROOT . '/includes/footer.php';

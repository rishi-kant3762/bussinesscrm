<?php
require __DIR__ . '/_init.php';
$auth->require('employees.view');
$u = $employees->find((int) ($_GET['id'] ?? 0));
if (!$u) { flash('error', 'Employee not found.'); redirect('modules/employees/index.php'); }
$id = (int) $u['id'];
$from = query_string('from'); $to = query_string('to');
$perf = $employees->performance($id, $from, $to);
$currency = setting($db, 'currency_symbol', '₹');
$query = function (string $sql) use ($db, $id): array { $s = $db->prepare($sql); $s->execute([$id]); return $s->fetchAll(); };
$leads = $query("SELECT l.id, l.lead_code, l.full_name, s.name status, s.color FROM leads l JOIN lead_statuses s ON s.id = l.status_id
                 WHERE l.deleted_at IS NULL AND l.assigned_to = ? ORDER BY l.id DESC LIMIT 8");
$tasks = $query("SELECT id, title, due_date, status FROM tasks WHERE deleted_at IS NULL AND assigned_to = ? AND status IN ('pending','in_progress') ORDER BY due_date LIMIT 8");
$history = $query('SELECT a.description, a.created_at FROM activity_logs a WHERE a.user_id = ? ORDER BY a.id DESC LIMIT 30');

$cards = [
    ['Leads assigned', (int) $perf['leads']['total']], ['Leads won', (int) $perf['leads']['won']], ['Conversion', $perf['conversion'] . '%'],
    ['Tasks completed', (int) $perf['tasks']['done'] . ' / ' . (int) $perf['tasks']['total']], ['Overdue tasks', (int) $perf['tasks']['overdue']],
    ['Follow-ups done', (int) $perf['followups']['done'] . ' / ' . (int) $perf['followups']['total']], ['Overdue follow-ups', (int) $perf['followups']['overdue']],
    ['Open deals', (int) $perf['deals']['open']], ['Won deal value', $currency . number_format($perf['deals']['won_value'], 2)],
];
$pageTitle = 'Employee Profile';
require ROOT . '/includes/header.php'; ?>
<div class="panel mb-3 d-flex flex-wrap align-items-center gap-2">
  <span class="avatar" style="width:48px;height:48px;font-size:1.2rem"><?= e(mb_strtoupper(mb_substr($u['full_name'], 0, 1))) ?></span>
  <div class="me-auto"><h2 class="mb-0 fs-5"><?= e($u['full_name']) ?></h2>
    <small class="text-secondary"><?= e($u['role_name']) ?> · <span class="badge <?= $u['status'] === 'active' ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= ucfirst($u['status']) ?></span></small></div>
  <?php if ($auth->can('leads.view') && $auth->can('records.view_all')): ?><a class="btn btn-outline-secondary" href="<?= url('modules/leads/index.php?assigned_to=' . $id) ?>">Their leads</a>
    <?php if ($auth->can('leads.edit')): ?><a class="btn btn-outline-secondary" href="<?= url('modules/leads/index.php?assigned_to=none') ?>">Assign leads</a><?php endif; ?><?php endif; ?>
  <?php if ($auth->can('tasks.create') && $u['status'] === 'active'): ?><a class="btn btn-outline-secondary" href="<?= url('modules/tasks/form.php?assigned_to=' . $id) ?>">Assign task</a><?php endif; ?>
  <?php if ($auth->can('employees.edit')): ?><a class="btn btn-primary" href="<?= url('modules/employees/form.php?id=' . $id) ?>"><i class="bi bi-pencil me-1"></i>Edit</a><?php endif; ?>
</div>
<div class="row g-3">
  <div class="col-lg-4"><section class="panel h-100"><h2>Details</h2><dl class="row mb-0">
    <?php foreach (['Email' => $u['email'], 'Mobile' => $u['mobile'], 'Department' => $u['department'], 'Designation' => $u['designation'],
                    'Last login' => $u['last_login_at'] ? date('d M Y, h:i A', strtotime($u['last_login_at'])) : 'Never',
                    'Joined' => date('d M Y', strtotime($u['created_at']))] as $k => $v): ?>
      <dt class="col-5 text-secondary fw-normal"><?= $k ?></dt><dd class="col-7 text-break"><?= $v ? e($v) : '—' ?></dd>
    <?php endforeach; ?></dl></section></div>
  <div class="col-lg-8"><section class="panel h-100"><h2>Performance</h2>
    <form class="row g-2 mb-3"><input type="hidden" name="id" value="<?= $id ?>">
      <div class="col-sm-4"><input class="form-control" type="date" name="from" value="<?= e($from) ?>" aria-label="From"></div>
      <div class="col-sm-4"><input class="form-control" type="date" name="to" value="<?= e($to) ?>" aria-label="To"></div>
      <div class="col-auto"><button class="btn btn-primary">Apply</button> <a class="btn btn-light" href="?id=<?= $id ?>">All time</a></div></form>
    <div class="stat-grid">
      <?php foreach ($cards as [$l, $v]): ?><div class="stat"><div><span><?= e($l) ?></span><strong><?= e($v) ?></strong></div></div><?php endforeach; ?>
    </div>
    <p class="small text-secondary mt-2 mb-0">Counts records created in the selected period (follow-ups by scheduled date).</p></section></div>

  <?php if ($auth->can('leads.view')): ?>
  <div class="col-lg-6"><section class="panel h-100"><h2>Recent leads</h2>
    <?php if (!$leads): ?><div class="empty"><i class="bi bi-person-plus"></i>No leads assigned.</div><?php endif; ?>
    <?php foreach ($leads as $l): ?><div class="list-row"><div><a class="fw-semibold" href="<?= url('modules/leads/view.php?id=' . $l['id']) ?>"><?= e($l['full_name']) ?></a><small class="d-block"><?= e($l['lead_code']) ?></small></div>
      <span class="badge" style="background:<?= e($l['color']) ?>"><?= e($l['status']) ?></span></div><?php endforeach; ?></section></div>
  <?php endif; ?>
  <?php if ($auth->can('tasks.view')): ?>
  <div class="col-lg-6"><section class="panel h-100"><h2>Open tasks</h2>
    <?php if (!$tasks): ?><div class="empty"><i class="bi bi-check2-square"></i>No open tasks.</div><?php endif; ?>
    <?php foreach ($tasks as $t): ?><div class="list-row"><div><a class="fw-semibold" href="<?= url('modules/tasks/view.php?id=' . $t['id']) ?>"><?= e($t['title']) ?></a>
      <small class="d-block <?= $t['due_date'] < date('Y-m-d') ? 'text-danger' : '' ?>">Due <?= e(date('d M Y', strtotime($t['due_date']))) ?></small></div></div><?php endforeach; ?></section></div>
  <?php endif; ?>
  <div class="col-12"><section class="panel"><h2>Activity history</h2>
    <?php if (!$history): ?><div class="empty"><i class="bi bi-clock-history"></i>No activity yet.</div><?php endif; ?>
    <?php foreach ($history as $h): ?><div class="list-row"><div class="text-break"><strong><?= e($h['description']) ?></strong><small><?= e(date('d M Y, h:i A', strtotime($h['created_at']))) ?></small></div></div><?php endforeach; ?></section></div>
</div>
<?php require ROOT . '/includes/footer.php';

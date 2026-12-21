<?php
require __DIR__ . '/includes/bootstrap.php';
require ROOT . '/includes/DashboardStats.php';
$auth->require('dashboard.view');

$stats = new DashboardStats($db, $auth);

if (isset($_GET['chart_data'])) {       // AJAX endpoint
    header('Content-Type: application/json');
    exit(json_encode(['currency' => setting($db, 'currency_symbol', '₹'), 'charts' => $stats->charts()]));
}

$pageTitle = 'Dashboard';
$scripts = ['assets/vendor/chartjs/chart.umd.js', 'assets/js/dashboard.js'];
require ROOT . '/includes/header.php'; ?>
<div class="stat-grid">
  <?php foreach ($stats->cards(setting($db, 'currency_symbol', '₹')) as [$label, $value, $icon]): ?>
    <div class="stat"><div><span><?= e($label) ?></span><strong><?= e($value) ?></strong></div><i class="bi bi-<?= $icon ?>"></i></div>
  <?php endforeach; ?>
</div>

<div class="row g-3 mt-0">
  <?php foreach ([['revenue', 'Monthly Revenue', 'payments.view', 'col-12'], ['sales', 'Sales Performance (won deals)', 'deals.view', 'col-lg-7'], ['source', 'Lead Sources', 'leads.view', 'col-lg-5']] as [$id, $title, $perm, $col]):
      if (!$auth->can($perm)) continue; ?>
    <div class="<?= $col ?>"><section class="panel h-100">
      <h2><?= $title ?></h2>
      <div class="chart-box" data-chart="<?= $id ?>"><div class="empty"><span class="spinner-border text-primary" role="status"></span>Loading…</div></div>
    </section></div>
  <?php endforeach; ?>

  <?php if ($auth->can('leads.view')): $rows = $stats->recentLeads(); ?>
  <div class="col-lg-4"><section class="panel h-100"><h2>Recent Leads</h2>
    <?php if (!$rows): ?><div class="empty"><i class="bi bi-person-plus"></i>No leads yet.</div><?php endif; ?>
    <?php foreach ($rows as $r): ?>
      <div class="list-row"><div><strong><?= e($r['full_name']) ?></strong><small><?= e($r['company_name']) ?></small></div>
        <span class="badge" style="background:<?= e($r['color']) ?>"><?= e($r['status']) ?></span></div>
    <?php endforeach; ?>
  </section></div>
  <?php endif; ?>

  <?php if ($auth->can('followups.view')): $rows = $stats->followups(); ?>
  <div class="col-lg-4"><section class="panel h-100"><h2>Follow-up Reminders <a class="small fw-normal float-end" href="<?= url('modules/followups/index.php') ?>">View all</a></h2>
    <?php if (!$rows): ?><div class="empty"><i class="bi bi-telephone"></i>No pending follow-ups.</div><?php endif; ?>
    <?php foreach ($rows as $r): ?>
      <div class="list-row"><div><strong><?= e($r['name']) ?></strong><small><?= e(date('d M, h:i A', strtotime($r['followup_at']))) ?></small></div>
        <span class="badge <?= $r['overdue'] ? 'text-bg-danger' : 'text-bg-primary' ?>"><?= $r['overdue'] ? 'Overdue' : 'Upcoming' ?></span></div>
    <?php endforeach; ?>
  </section></div>
  <?php endif; ?>

  <div class="col-lg-4"><section class="panel h-100"><h2>Recent Activities</h2>
    <?php $rows = $stats->activities(); if (!$rows): ?><div class="empty"><i class="bi bi-clock-history"></i>No activity yet.</div><?php endif; ?>
    <?php foreach ($rows as $r): ?>
      <div class="list-row"><div><strong><?= e($r['description']) ?></strong><small><?= e($r['full_name']) ?> · <?= e(date('d M, h:i A', strtotime($r['created_at']))) ?></small></div></div>
    <?php endforeach; ?>
  </section></div>
</div>
<?php require ROOT . '/includes/footer.php';

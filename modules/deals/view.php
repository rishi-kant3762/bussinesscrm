<?php
require __DIR__ . '/_init.php';
$auth->require('deals.view');
$d = $deals->find((int) ($_GET['id'] ?? 0));
if (!$d) { flash('error', 'Deal not found.'); redirect('modules/deals/index.php'); }
$id = (int) $d['id'];
$h = $db->prepare("SELECT a.description, a.created_at, u.full_name FROM activity_logs a LEFT JOIN users u ON u.id = a.user_id WHERE a.entity_type = 'deal' AND a.entity_id = ? ORDER BY a.id DESC LIMIT 50");
$h->execute([$id]);
$currency = setting($db, 'currency_symbol', '₹');
$rows = ['Stage' => DealService::STAGES[$d['stage']], 'Deal value' => $currency . number_format((float) $d['value'], 2),
         'Expected closing' => $d['expected_close_date'] ? date('d M Y', strtotime($d['expected_close_date'])) : '—',
         'Assigned to' => $d['assigned_name'] ?? 'Unassigned', 'Created' => date('d M Y', strtotime($d['created_at'])),
         'Closed on' => $d['closed_at'] ? date('d M Y', strtotime($d['closed_at'])) : '—'];
$pageTitle = 'Deal';
require ROOT . '/includes/header.php'; ?>
<div class="panel mb-3 d-flex flex-wrap align-items-center gap-2">
  <h2 class="mb-0 fs-5 me-auto"><?= e($d['name']) ?></h2>
  <?php if ($auth->can('deals.edit')): ?><a class="btn btn-primary" href="<?= url('modules/deals/form.php?id=' . $id) ?>"><i class="bi bi-pencil me-1"></i>Edit</a><?php endif; ?>
</div>
<div class="row g-3">
  <div class="col-lg-5"><section class="panel h-100"><h2>Deal details</h2><dl class="row mb-0">
    <?php foreach ($rows as $k => $v): ?><dt class="col-5 text-secondary fw-normal"><?= $k ?></dt><dd class="col-7"><?= e($v) ?></dd><?php endforeach; ?>
    <dt class="col-5 text-secondary fw-normal">Customer</dt><dd class="col-7"><?php if ($d['customer_id'] && $auth->can('customers.view')): ?><a href="<?= url('modules/customers/view.php?id=' . $d['customer_id']) ?>"><?= e($d['customer_name']) ?></a><?= '' ?><?php else: ?><?= e($d['customer_name'] ?? '—') ?><?php endif; ?></dd>
    <dt class="col-5 text-secondary fw-normal">Related lead</dt><dd class="col-7"><?php if ($d['lead_id'] && $auth->can('leads.view')): ?><a href="<?= url('modules/leads/view.php?id=' . $d['lead_id']) ?>"><?= e($d['lead_code'] . ' · ' . $d['lead_name']) ?></a><?php else: ?>—<?php endif; ?></dd>
  </dl></section></div>
  <div class="col-lg-7"><section class="panel h-100"><h2>History</h2>
    <?php foreach ($h->fetchAll() as $r): ?><div class="list-row"><div class="text-break"><strong><?= e($r['description']) ?></strong><small><?= e($r['full_name']) ?> · <?= e(date('d M Y, h:i A', strtotime($r['created_at']))) ?></small></div></div><?php endforeach; ?>
  </section></div>
</div>
<?php require ROOT . '/includes/footer.php';

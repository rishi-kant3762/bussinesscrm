<?php
require __DIR__ . '/_init.php';
$auth->require('deals.view');

if (is_post() && post('action') === 'delete') {
    $auth->require('deals.delete');
    csrf_verify();
    $ok = $deals->delete((int) post('id'));
    flash($ok ? 'success' : 'error', $ok ? 'Deal deleted.' : 'Deal not found.');
    redirect('modules/deals/index.php' . ($_GET ? '?' . http_build_query($_GET) : ''));
}
$view = query_string('view') === 'list' ? 'list' : 'board';
$filters = ['q' => query_string('q'), 'employee' => query_string('employee'), 'stage' => $view === 'list' ? query_string('stage') : ''];
$currency = setting($db, 'currency_symbol', '₹');
$money = fn($v) => $currency . number_format((float) $v, 2);
$canEdit = $auth->can('deals.edit');

$pageTitle = 'Deals & Sales';
$scripts = ['assets/js/deals.js'];
require ROOT . '/includes/header.php'; ?>
<div class="d-flex flex-wrap gap-2 mb-3 align-items-center">
  <?php if ($auth->can('deals.create')): ?><a class="btn btn-primary" href="<?= url('modules/deals/form.php') ?>"><i class="bi bi-plus-lg me-1"></i>Create Deal</a><?php endif; ?>
  <div class="btn-group ms-auto">
    <a class="btn btn-outline-secondary <?= $view === 'board' ? 'active' : '' ?>" href="?<?= e(http_build_query(array_merge($_GET, ['view' => 'board']))) ?>"><i class="bi bi-kanban me-1"></i>Pipeline</a>
    <a class="btn btn-outline-secondary <?= $view === 'list' ? 'active' : '' ?>" href="?<?= e(http_build_query(array_merge($_GET, ['view' => 'list']))) ?>"><i class="bi bi-list-ul me-1"></i>List</a>
  </div>
</div>
<div class="panel mb-3">
  <form class="row g-2"><input type="hidden" name="view" value="<?= $view ?>">
    <div class="col-md-4"><input class="form-control" name="q" value="<?= e($filters['q']) ?>" placeholder="Search deal, customer or lead"></div>
    <?php if ($auth->can('records.view_all')): ?>
    <div class="col-6 col-md-3"><select class="form-select" name="employee" aria-label="Employee"><option value="">All employees</option>
      <?php foreach (active_users($db) as $v => $l): ?><option value="<?= $v ?>" <?= $filters['employee'] === (string) $v ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <?php endif; ?>
    <?php if ($view === 'list'): ?><div class="col-6 col-md-2"><select class="form-select" name="stage" aria-label="Stage"><option value="">All stages</option>
      <?php foreach (DealService::STAGES as $v => $l): ?><option value="<?= $v ?>" <?= $filters['stage'] === $v ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div><?php endif; ?>
    <div class="col-auto"><button class="btn btn-primary">Filter</button> <a class="btn btn-light" href="?view=<?= $view ?>">Reset</a></div>
  </form>
</div>

<?php if ($view === 'board'): $board = $deals->board($filters); $today = date('Y-m-d'); ?>
<div class="kanban" data-currency="<?= e($currency) ?>" data-ajax="<?= url('modules/deals/ajax.php') ?>" data-edit="<?= $canEdit ? 1 : 0 ?>">
  <?php foreach ($board as $stage => $col): ?>
  <section class="kcol kcol-<?= $stage ?>">
    <header><strong><?= e($col['label']) ?></strong> <span class="badge text-bg-light kcount" data-count="<?= $col['count'] ?>"><?= $col['count'] ?></span>
      <small class="ktotal d-block text-secondary" data-total="<?= $col['total'] ?>"><?= e($money($col['total'])) ?></small></header>
    <div class="kbody" data-stage="<?= $stage ?>">
      <?php foreach ($col['deals'] as $d): $link = url('modules/deals/view.php?id=' . $d['id']); $late = $d['expected_close_date'] && $d['expected_close_date'] < $today && !in_array($stage, ['won', 'lost'], true); ?>
        <article class="kcard" data-id="<?= $d['id'] ?>" data-value="<?= e($d['value']) ?>" <?= $canEdit ? 'draggable="true"' : '' ?>>
          <a class="fw-semibold text-decoration-none d-block" href="<?= $link ?>"><?= e($d['name']) ?></a>
          <small class="d-block text-secondary"><?= e($d['customer_name'] ?? $d['lead_name'] ?? '') ?></small>
          <div class="d-flex justify-content-between mt-1"><strong><?= e($money($d['value'])) ?></strong>
            <small class="<?= $late ? 'text-danger' : 'text-secondary' ?>"><?= $d['expected_close_date'] ? e(date('d M', strtotime($d['expected_close_date']))) : '' ?></small></div>
          <small class="text-secondary"><i class="bi bi-person"></i> <?= e($d['assigned_name'] ?? 'Unassigned') ?></small>
          <?php if ($canEdit): ?><select class="form-select form-select-sm mt-2 kmove" aria-label="Move deal">
            <?php foreach (DealService::STAGES as $v => $l): ?><option value="<?= $v ?>" <?= $v === $stage ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select><?php endif; ?>
        </article>
      <?php endforeach; ?>
      <?php if ($col['count'] > count($col['deals'])): ?><small class="text-secondary d-block text-center">Showing latest <?= count($col['deals']) ?> — use List view for all</small><?php endif; ?>
    </div>
  </section>
  <?php endforeach; ?>
</div>
<?php else:
    [$from, $args] = $deals->from($filters);
    $p = paginate($db, $deals->cols(), $from, $args, 'd.id DESC'); ?>
<div class="panel">
  <?php if (!$p['rows']): ?><div class="empty"><i class="bi bi-kanban"></i>No deals found.</div><?php else: ?>
  <div class="table-responsive"><table class="table table-hover align-middle">
    <thead><tr><th>Deal</th><th>Customer / Lead</th><th>Value</th><th>Stage</th><th>Expected close</th><th>Assigned</th><th>Actions</th></tr></thead><tbody>
    <?php foreach ($p['rows'] as $d): ?>
      <tr><td><a class="fw-semibold text-decoration-none" href="<?= url('modules/deals/view.php?id=' . $d['id']) ?>"><?= e($d['name']) ?></a></td>
        <td><?= e($d['customer_name'] ?? $d['lead_name']) ?></td><td><?= e($money($d['value'])) ?></td>
        <td><span class="badge stage-<?= $d['stage'] ?>"><?= e(DealService::STAGES[$d['stage']]) ?></span></td>
        <td class="text-nowrap"><?= $d['expected_close_date'] ? e(date('d M Y', strtotime($d['expected_close_date']))) : '—' ?></td><td><?= e($d['assigned_name'] ?? 'Unassigned') ?></td>
        <td class="text-nowrap"><?php if ($auth->can('deals.edit')): ?><a class="btn btn-sm btn-light" href="<?= url('modules/deals/form.php?id=' . $d['id']) ?>" title="Edit"><i class="bi bi-pencil"></i></a><?php endif; ?>
          <?php if ($auth->can('deals.delete')) action_button('delete', (int) $d['id'], 'trash', 'Delete', 'Delete this deal?', 'btn-light text-danger'); ?></td></tr>
    <?php endforeach; ?></tbody></table></div>
  <?php pager($p); endif; ?>
</div>
<?php endif; ?>
<?php require ROOT . '/includes/footer.php';

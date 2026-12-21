<?php
require __DIR__ . '/_init.php';
$auth->require('leads.view');
$opt = $leads->options();
$preset = fn(string $k) => is_string($_GET[$k] ?? null) ? $_GET[$k] : '';
$canAssign = $auth->can('leads.edit') && $leads->seesAll();

$pageTitle = 'Leads';
$styles = ['assets/vendor/datatables/dataTables.bootstrap5.min.css'];
$scripts = ['assets/vendor/datatables/dataTables.min.js', 'assets/vendor/datatables/dataTables.bootstrap5.min.js', 'assets/js/leads.js'];
require ROOT . '/includes/header.php'; ?>
<div class="d-flex flex-wrap gap-2 mb-3">
  <?php if ($auth->can('leads.create')): ?>
    <a class="btn btn-primary" href="<?= url('modules/leads/form.php') ?>"><i class="bi bi-plus-lg me-1"></i>Add Lead</a>
    <a class="btn btn-outline-secondary" href="<?= url('modules/leads/import.php') ?>"><i class="bi bi-upload me-1"></i>Import</a>
  <?php endif; ?>
  <button class="btn btn-outline-secondary js-export" data-format="xlsx"><i class="bi bi-file-earmark-excel me-1"></i>Excel</button>
  <button class="btn btn-outline-secondary js-export" data-format="csv"><i class="bi bi-filetype-csv me-1"></i>CSV</button>
  <?php if ($auth->can('settings.edit')): ?>
    <a class="btn btn-outline-secondary ms-auto" href="<?= url('modules/leads/statuses.php') ?>"><i class="bi bi-tags me-1"></i>Lead Statuses</a>
  <?php endif; ?>
</div>
<div class="panel">
  <form class="row g-2 mb-3" id="filters" data-ajax="<?= url('modules/leads/ajax.php') ?>" data-export="<?= url('modules/leads/export.php') ?>">
    <div class="col-12 col-md-4 col-xl-3"><input class="form-control" name="q" value="<?= e($preset('q')) ?>" placeholder="Search name, phone, email, city, ID"></div>
    <?php
    $filters = ['status_id' => 'All statuses', 'source_id' => 'All sources', 'service_id' => 'All services', 'priority' => 'All priorities'];
    if ($leads->seesAll()) $filters['assigned_to'] = 'All employees';
    foreach ($filters as $name => $all): ?>
      <div class="col-6 col-md-4 col-xl-2"><select class="form-select" name="<?= $name ?>" aria-label="<?= $all ?>">
        <option value=""><?= $all ?></option>
        <?php if ($name === 'assigned_to'): ?><option value="none">Unassigned</option><?php endif; ?>
        <?php foreach ($opt[$name] as $v => $l): ?><option value="<?= e($v) ?>" <?= $preset($name) === (string) $v ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
      </select></div>
    <?php endforeach; ?>
    <div class="col-6 col-md-4 col-xl-2"><input class="form-control" type="date" name="from" title="Created from" aria-label="Created from"></div>
    <div class="col-6 col-md-4 col-xl-2"><input class="form-control" type="date" name="to" title="Created to" aria-label="Created to"></div>
    <div class="col-auto"><button type="reset" class="btn btn-light">Reset</button></div>
  </form>

  <?php if ($canAssign || $auth->can('leads.delete')): ?>
  <div class="bulk-bar d-none" id="bulkBar">
    <strong><span id="bulkCount">0</span> selected</strong>
    <?php if ($canAssign): ?>
      <select class="form-select form-select-sm w-auto" id="bulkUser" aria-label="Assign to">
        <option value="">Assign to…</option><option value="0">Unassign</option>
        <?php foreach ($opt['assigned_to'] as $v => $l): ?><option value="<?= $v ?>"><?= e($l) ?></option><?php endforeach; ?>
      </select>
      <button class="btn btn-sm btn-primary" id="bulkAssign">Assign</button>
    <?php endif; ?>
    <?php if ($auth->can('leads.delete')): ?><button class="btn btn-sm btn-outline-danger" id="bulkDelete">Delete</button><?php endif; ?>
  </div>
  <?php endif; ?>

  <div class="table-responsive">
    <table class="table table-hover align-middle w-100" id="leadsTable" data-select="<?= $canAssign || $auth->can('leads.delete') ? 1 : 0 ?>">
      <thead><tr><th><input type="checkbox" class="form-check-input" id="checkAll" aria-label="Select all"></th>
        <th>Lead</th><th>Contact</th><th>Status</th><th>Priority</th><th>Budget</th><th>Assigned</th><th>Created</th><th>Actions</th></tr></thead>
      <tbody></tbody>
    </table>
  </div>
</div>
<?php require ROOT . '/includes/footer.php';

<?php
require __DIR__ . '/_init.php';
$id = (int) ($_GET['id'] ?? 0);
$auth->require($id ? 'deals.edit' : 'deals.create');
$deal = null;
if ($id && !($deal = $deals->find($id))) { flash('error', 'Deal not found.'); redirect('modules/deals/index.php'); }

$data = $deal ?? ['name' => '', 'customer_id' => (int) ($_GET['customer_id'] ?? 0) ?: '', 'lead_id' => (int) ($_GET['lead_id'] ?? 0) ?: '',
                  'value' => '', 'expected_close_date' => '', 'stage' => 'qualification', 'assigned_to' => $auth->id()];
$errors = [];
if (is_post()) {
    csrf_verify();
    [$data, $errors] = $deals->validate($_POST, $deal);
    if (!$errors) {
        $newId = $deals->save($data, $deal);
        flash('success', 'Deal saved.');
        redirect('modules/deals/view.php?id=' . $newId);
    }
}
$opt = $deals->options($deal);
$err = fn(string $k) => isset($errors[$k]) ? '<div class="invalid-feedback d-block">' . e($errors[$k]) . '</div>' : '';
$select = function (string $k, string $label, array $items, bool $search = false, bool $blank = true) use ($data, $err) { ?>
  <div class="col-md-6"><label class="form-label" for="<?= $k ?>"><?= $label ?></label>
    <select class="form-select <?= $search ? 'js-select' : '' ?>" id="<?= $k ?>" name="<?= $k ?>">
      <?php if ($blank): ?><option value="">— None —</option><?php endif; ?>
      <?php foreach ($items as $v => $l): ?><option value="<?= e($v) ?>" <?= (string) ($data[$k] ?? '') === (string) $v ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select><?= $err($k) ?></div>
<?php };
$pageTitle = $deal ? 'Edit Deal' : 'Create Deal';
$styles = ['assets/vendor/select2/select2.min.css'];
$scripts = ['assets/vendor/select2/select2.min.js'];
require ROOT . '/includes/header.php'; ?>
<form method="post" class="panel" style="max-width:820px" novalidate>
  <?= csrf_field() ?>
  <div class="row g-3 mb-3">
    <div class="col-12"><label class="form-label" for="name">Deal name</label><input class="form-control <?= isset($errors['name']) ? 'is-invalid' : '' ?>" id="name" name="name" value="<?= e($data['name']) ?>" maxlength="180" required><?= $err('name') ?></div>
    <?php $select('customer_id', 'Customer', $opt['customer_id'], true); $select('lead_id', 'Related lead', $opt['lead_id'], true); ?>
    <div class="col-md-4"><label class="form-label" for="value">Deal value</label><input class="form-control <?= isset($errors['value']) ? 'is-invalid' : '' ?>" id="value" name="value" type="number" min="0" step="0.01" value="<?= e($data['value']) ?>" required><?= $err('value') ?></div>
    <div class="col-md-4"><label class="form-label" for="expected_close_date">Expected closing date</label><input class="form-control" id="expected_close_date" name="expected_close_date" type="date" value="<?= e($data['expected_close_date']) ?>"><?= $err('expected_close_date') ?></div>
    <div class="col-md-4"><label class="form-label" for="stage">Stage</label><select class="form-select" id="stage" name="stage">
      <?php foreach (DealService::STAGES as $v => $l): ?><option value="<?= $v ?>" <?= $data['stage'] === $v ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select><?= $err('stage') ?></div>
    <?php if ($auth->can('records.view_all')) $select('assigned_to', 'Assigned employee', $opt['assigned_to'], false, false); ?>
  </div>
  <p class="small text-secondary">Marking a deal <strong>Won</strong> also marks its related lead as Won and creates the customer if needed.</p>
  <button class="btn btn-primary">Save Deal</button> <a class="btn btn-light" href="<?= url($deal ? 'modules/deals/view.php?id=' . $id : 'modules/deals/index.php') ?>">Cancel</a>
</form>
<?php require ROOT . '/includes/footer.php';

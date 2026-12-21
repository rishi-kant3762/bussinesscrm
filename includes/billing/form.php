<?php
require __DIR__ . '/_boot.php';
$id = (int) ($_GET['id'] ?? 0);
$auth->require($c['perm'] . ($id ? '.edit' : '.create'));
$doc = null;
if ($id && !($doc = $svc->find($id))) {
  flash('error', $c['label'] . ' not found.');
  redirect("modules/{$c['dir']}/index.php");
}
$locked = $type === 'invoice' && $doc && (float) $doc['paid'] > 0;
if ($doc && $type === 'invoice' && $doc['payment_status'] === 'cancelled') {
  flash('error', 'A cancelled invoice cannot be edited. Reopen it first.');
  redirect("modules/invoices/view.php?id=$id");
}

$tax = setting($db, 'default_tax_percent', '18');
$termDays = max(0, (int) setting($db, 'payment_terms_days', '15'));
$blank = ['service_id' => '', 'description' => '', 'quantity' => '1', 'price' => '', 'discount' => '0', 'tax_percent' => $tax];
$d = $doc ? ['customer_id' => $doc['customer_id'], 'date' => $doc[$c['date']], 'due' => $doc[$c['due']], 'text' => $doc[$c['text']], 'status' => $doc['status'] ?? '', 'deal_id' => $doc['deal_id'] ?? '']
  : [
    'customer_id' => (int) ($_GET['customer_id'] ?? 0) ?: '',
    'date' => date('Y-m-d'),
    'due' => date('Y-m-d', strtotime("+$termDays days")),
    'text' => setting($db, $type === 'quotation' ? 'default_terms' : 'default_invoice_notes'),
    'status' => 'draft',
    'deal_id' => ''
  ];
$rows = $doc ? array_map(fn($i) => array_map('strval', array_intersect_key($i, $blank)), $doc['items']) : [$blank];
$errors = [];
if (is_post()) {
  csrf_verify();
  [$d, $calc, $errors] = $svc->validate($_POST, $doc, $locked);
  if (!$errors) {
    $newId = $svc->save($d, $calc, $doc);
    flash('success', $c['label'] . ' saved.');
    redirect("modules/{$c['dir']}/view.php?id=$newId");
  }
  if (!$locked) {
    $rows = [];
    foreach ((array) ($_POST['items'] ?? []) as $r) {
      if (is_array($r)) $rows[] = array_map(fn($k) => is_string($r[$k] ?? null) ? $r[$k] : '', array_combine(array_keys($blank), array_keys($blank)));
    }
    $rows = $rows ?: [$blank];
  }
}
$services = $svc->services();
$err = fn(string $k) => isset($errors[$k]) ? '<div class="invalid-feedback d-block">' . e($errors[$k]) . '</div>' : '';
$bad = fn(string $k) => isset($errors[$k]) ? ' is-invalid' : '';

$pageTitle = ($doc ? 'Edit ' . $doc[$c['number']] : 'Create ' . $c['label']);
$styles = ['assets/vendor/select2/select2.min.css'];
$scripts = ['assets/vendor/select2/select2.min.js', 'assets/js/billing.js'];
require ROOT . '/includes/header.php'; ?>
<form method="post" class="panel" novalidate id="billForm" data-currency="<?= e($currency) ?>">
  <?= csrf_field() ?>
  <?php if ($errors): ?><div class="alert alert-danger" role="alert">Please correct the highlighted fields.</div><?php endif; ?>
  <?php if ($locked): ?><div class="alert alert-info">Payments are recorded on this invoice, so the customer, date and items are locked. You can still change the due date and notes.</div><?php endif; ?>
  <div class="row g-3 mb-3">
    <div class="col-md-6"><label class="form-label" for="customer_id">Customer</label>
      <select class="form-select js-select<?= $bad('customer_id') ?>" id="customer_id" name="customer_id" <?= $locked ? 'disabled' : '' ?>>
        <option value="">— Search customer —</option>
        <?php foreach ($svc->customers($doc) as $v => $l): ?><option value="<?= $v ?>" <?= (string) $d['customer_id'] === (string) $v ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
      </select><?= $err('customer_id') ?>
    </div>
    <?php if ($type === 'quotation'): ?>
      <div class="col-md-6"><label class="form-label" for="deal_id">Related deal (optional)</label>
        <select class="form-select js-select<?= $bad('deal_id') ?>" id="deal_id" name="deal_id">
          <option value="">— None —</option>
          <?php foreach ($svc->deals($doc) as $v => $l): ?><option value="<?= $v ?>" <?= (string) $d['deal_id'] === (string) $v ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
        </select><?= $err('deal_id') ?>
      </div>
    <?php endif; ?>
    <div class="col-md-4"><label class="form-label" for="date"><?= $c['label'] ?> date</label><input class="form-control<?= $bad('date') ?>" type="date" id="date" name="<?= $c['date'] ?>" value="<?= e($d['date']) ?>" <?= $locked ? 'disabled' : '' ?>><?= $err('date') ?></div>
    <div class="col-md-4"><label class="form-label" for="due"><?= $c['dueLabel'] ?></label><input class="form-control<?= $bad('due') ?>" type="date" id="due" name="<?= $c['due'] ?>" value="<?= e($d['due']) ?>"><?= $err('due') ?></div>
    <?php if ($type === 'quotation'): ?>
      <div class="col-md-4"><label class="form-label" for="status">Status</label><select class="form-select" id="status" name="status">
          <?php foreach ($c['statuses'] as $v => $l): ?><option value="<?= $v ?>" <?= $d['status'] === $v ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
    <?php endif; ?>
  </div>

  <h2>Products / Services</h2>
  <?= $err('items') ?>
  <div class="table-responsive">
    <table class="table table-sm align-middle" id="billItems">
      <thead>
        <tr>
          <th>Service</th>
          <th>Description</th>
          <th class="text-end">Qty</th>
          <th class="text-end">Price</th>
          <th class="text-end">Discount</th>
          <th class="text-end">Tax %</th>
          <th class="text-end">Amount</th>
          <th></th>
        </tr>
      </thead>
      <tbody><?php foreach ($rows as $n => $it) item_row((string) $n, $it, $services, $locked); ?></tbody>
    </table>
  </div>
  <?php if (!$locked): ?><button type="button" class="btn btn-sm btn-outline-primary mb-3" id="addRow"><i class="bi bi-plus-lg me-1"></i>Add item</button><?php endif; ?>
  <template id="rowTpl"><?php item_row('__i__', $blank, $services, false); ?></template>

  <div class="row g-3">
    <div class="col-lg-7"><label class="form-label" for="text"><?= $c['textLabel'] ?></label><textarea class="form-control<?= $bad('text') ?>" id="text" name="<?= $c['text'] ?>" rows="5"><?= e($d['text']) ?></textarea><?= $err('text') ?></div>
    <div class="col-lg-5">
      <table class="table table-borderless totals-box mb-0">
        <tr>
          <td>Subtotal</td>
          <td class="text-end" id="tSub">0.00</td>
        </tr>
        <tr>
          <td>Discount</td>
          <td class="text-end" id="tDisc">0.00</td>
        </tr>
        <tr>
          <td>Tax</td>
          <td class="text-end" id="tTax">0.00</td>
        </tr>
        <tr class="fw-bold fs-5">
          <td>Total</td>
          <td class="text-end" id="tTotal">0.00</td>
        </tr>
      </table>
    </div>
  </div>
  <button class="btn btn-primary mt-3">Save <?= $c['label'] ?></button>
  <a class="btn btn-light mt-3" href="<?= url("modules/{$c['dir']}/" . ($doc ? "view.php?id=$id" : 'index.php')) ?>">Cancel</a>
</form>
<?php require ROOT . '/includes/footer.php';

<?php
require __DIR__ . '/_boot.php';
$auth->require($c['perm'] . '.view');
$doc = $svc->find((int) ($_GET['id'] ?? 0));
if (!$doc) {
  flash('error', $c['label'] . ' not found.');
  redirect("modules/{$c['dir']}/index.php");
}
$id = (int) $doc['id'];
$self = url("modules/{$c['dir']}/view.php?id=$id");

if (is_post()) {
  csrf_verify();
  $action = post('action');
  if ($action === 'delete') {
    $auth->require($c['perm'] . '.delete');
    $err = $svc->delete($doc);
    flash($err ? 'error' : 'success', $err ?? $c['label'] . ' deleted.');
    redirect($err ? "modules/{$c['dir']}/view.php?id=$id" : "modules/{$c['dir']}/index.php");
  }
  if ($action === 'convert' && $type === 'quotation') {
    $auth->require('invoices.create');
    $invId = $svc->toInvoice($doc);
    flash('success', 'Invoice ready.');
    redirect('modules/invoices/view.php?id=' . $invId);
  }
  $auth->require($c['perm'] . '.edit');
  if ($action === 'status' || $action === 'cancel' || $action === 'reopen') {
    $new = $action === 'status' ? post('status') : ($action === 'cancel' ? 'cancelled' : 'unpaid');
    $err = $svc->setStatus($doc, $new);
    flash($err ? 'error' : 'success', $err ?? 'Status updated.');
  }
  redirect("modules/{$c['dir']}/view.php?id=$id");
}
$linked = [];
if ($type === 'quotation' && $auth->can('invoices.view')) {
  $s = $db->prepare('SELECT id, invoice_number FROM invoices WHERE quotation_id = ? AND deleted_at IS NULL');
  $s->execute([$id]);
  $linked = $s->fetchAll();
} elseif ($type === 'invoice' && $doc['quotation_id'] && $auth->can('quotations.view')) {
  $s = $db->prepare('SELECT id, quotation_number FROM quotations WHERE id = ? AND deleted_at IS NULL');
  $s->execute([$doc['quotation_id']]);
  $linked = $s->fetchAll();
}
$payments = [];
if ($type === 'invoice' && $auth->can('payments.view')) {
  $s = $db->prepare('SELECT p.*, u.full_name recorded_name FROM payments p LEFT JOIN users u ON u.id = p.recorded_by WHERE p.invoice_id = ? AND p.deleted_at IS NULL ORDER BY p.payment_date DESC, p.id DESC');
  $s->execute([$id]);
  $payments = $s->fetchAll();
}
$balance = $type === 'invoice' ? max(0, round($doc['total'] - $doc['paid'], 2)) : 0;
$cancelled = $type === 'invoice' && $doc['payment_status'] === 'cancelled';

$pageTitle = $doc[$c['number']];
require ROOT . '/includes/header.php'; ?>
<div class="panel mb-3 d-flex flex-wrap align-items-center gap-2">
  <div class="me-auto">
    <h2 class="mb-1 fs-5"><?= e($doc[$c['number']]) ?></h2><?= billing_badge($svc, $doc) ?>
  </div>
  <?php if ($auth->can($c['perm'] . '.edit') && !$cancelled): ?><a class="btn btn-primary" href="<?= url("modules/{$c['dir']}/form.php?id=$id") ?>"><i class="bi bi-pencil me-1"></i>Edit</a><?php endif; ?>
  <a class="btn btn-outline-secondary" href="<?= url("modules/{$c['dir']}/pdf.php?id=$id") ?>"><i class="bi bi-file-earmark-pdf me-1"></i>PDF</a>
  <a class="btn btn-outline-secondary" href="<?= url("modules/{$c['dir']}/print.php?id=$id") ?>" target="_blank" rel="noopener"><i class="bi bi-printer me-1"></i>Print</a>
  <?php if ($type === 'invoice' && $auth->can('payments.create') && !$cancelled && $balance > 0): ?><a class="btn btn-success" href="<?= url('modules/payments/form.php?invoice_id=' . $id) ?>"><i class="bi bi-cash-coin me-1"></i>Record payment</a><?php endif; ?>
  <?php if ($type === 'quotation' && $auth->can('invoices.create') && !$linked): ?>
    <form method="post" class="js-confirm" data-title="Create an invoice from this quotation?"><?= csrf_field() ?><input type="hidden" name="action" value="convert"><button class="btn btn-outline-primary"><i class="bi bi-receipt me-1"></i>Convert to invoice</button></form>
  <?php endif; ?>
  <?php if ($type === 'invoice' && $auth->can('invoices.edit')): ?>
    <form method="post" class="js-confirm" data-title="<?= $cancelled ? 'Reopen this invoice?' : 'Cancel this invoice?' ?>"><?= csrf_field() ?><input type="hidden" name="action" value="<?= $cancelled ? 'reopen' : 'cancel' ?>">
      <button class="btn btn-outline-secondary"><?= $cancelled ? 'Reopen' : 'Cancel invoice' ?></button>
    </form>
  <?php endif; ?>
  <?php if ($auth->can($c['perm'] . '.delete')): ?><form method="post" class="js-confirm" data-title="Delete this <?= strtolower($c['label']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><button class="btn btn-outline-danger" aria-label="Delete"><i class="bi bi-trash"></i></button></form><?php endif; ?>
</div>
<div class="row g-3 mb-3">
  <div class="col-lg-6">
    <section class="panel h-100">
      <h2>Customer</h2>
      <?php if ($auth->can('customers.view')): ?><a class="fw-semibold" href="<?= url('modules/customers/view.php?id=' . $doc['customer_id']) ?>"><?= e($doc['customer_name']) ?></a><?php else: ?><strong><?= e($doc['customer_name']) ?></strong><?php endif; ?>
      <?php foreach (array_filter([$doc['customer_company'], implode(', ', array_filter([$doc['customer_address'], $doc['customer_city'], $doc['customer_state']])), $doc['customer_phone'], $doc['customer_email'], $doc['customer_gst'] ? 'GST: ' . $doc['customer_gst'] : '']) as $line): ?>
        <div class="text-secondary"><?= e($line) ?></div><?php endforeach; ?>
    </section>
  </div>
  <div class="col-lg-6">
    <section class="panel h-100">
      <h2>Details</h2>
      <dl class="row mb-0">
        <dt class="col-5 text-secondary fw-normal"><?= $c['label'] ?> date</dt>
        <dd class="col-7"><?= e(date('d M Y', strtotime($doc[$c['date']]))) ?></dd>
        <dt class="col-5 text-secondary fw-normal"><?= $c['dueLabel'] ?></dt>
        <dd class="col-7"><?= $doc[$c['due']] ? e(date('d M Y', strtotime($doc[$c['due']]))) : '—' ?></dd>
        <?php foreach ($linked as $l): $k = $type === 'quotation' ? 'invoice' : 'quotation'; ?>
          <dt class="col-5 text-secondary fw-normal"><?= $type === 'quotation' ? 'Invoice' : 'From quotation' ?></dt>
          <dd class="col-7"><a href="<?= url("modules/{$k}s/view.php?id=" . $l['id']) ?>"><?= e($l[$k . '_number']) ?></a></dd>
        <?php endforeach; ?>
        <?php if ($type === 'quotation'): ?><dt class="col-5 text-secondary fw-normal">Status</dt>
          <dd class="col-7">
            <?php if ($auth->can('quotations.edit')): ?><form method="post" class="d-flex gap-2"><?= csrf_field() ?><input type="hidden" name="action" value="status">
                <select class="form-select form-select-sm" name="status" aria-label="Status"><?php foreach ($c['statuses'] as $v => $l): ?><option value="<?= $v ?>" <?= $doc['status'] === $v ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
                <button class="btn btn-sm btn-primary">Update</button>
              </form><?php else: ?><?= billing_badge($svc, $doc) ?><?php endif; ?></dd><?php endif; ?>
      </dl>
    </section>
  </div>
</div>
<section class="panel mb-3">
  <h2>Products / Services</h2>
  <div class="table-responsive">
    <table class="table align-middle">
      <thead>
        <tr>
          <th>#</th>
          <th>Description</th>
          <th class="text-end">Qty</th>
          <th class="text-end">Price</th>
          <th class="text-end">Discount</th>
          <th class="text-end">Tax</th>
          <th class="text-end">Amount</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($doc['items'] as $n => $it): ?><tr>
            <td><?= $n + 1 ?></td>
            <td class="text-break"><?= e($it['description']) ?></td>
            <td class="text-end"><?= e(rtrim(rtrim(number_format((float) $it['quantity'], 2), '0'), '.')) ?></td>
            <td class="text-end"><?= e(number_format((float) $it['price'], 2)) ?></td>
            <td class="text-end"><?= e(number_format((float) $it['discount'], 2)) ?></td>
            <td class="text-end"><?= e(rtrim(rtrim(number_format((float) $it['tax_percent'], 2), '0'), '.')) ?>%</td>
            <td class="text-end"><?= e(number_format((float) $it['line_total'], 2)) ?></td>
          </tr><?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="row">
    <div class="col-lg-7"><?php if ($doc[$c['text']]): ?><strong><?= $c['textLabel'] ?></strong>
        <p class="text-secondary text-break"><?= nl2br(e($doc[$c['text']])) ?></p><?php endif; ?>
    </div>
    <div class="col-lg-5">
      <table class="table table-borderless mb-0 totals-box">
        <tr>
          <td>Subtotal</td>
          <td class="text-end"><?= e($money($doc['subtotal'])) ?></td>
        </tr>
        <tr>
          <td>Discount</td>
          <td class="text-end">−<?= e($money($doc['discount'])) ?></td>
        </tr>
        <tr>
          <td>Tax</td>
          <td class="text-end"><?= e($money($doc['tax'])) ?></td>
        </tr>
        <tr class="fw-bold fs-5">
          <td>Total</td>
          <td class="text-end"><?= e($money($doc['total'])) ?></td>
        </tr>
        <?php if ($type === 'invoice'): ?><tr>
            <td>Paid</td>
            <td class="text-end"><?= e($money($doc['paid'])) ?></td>
          </tr>
          <tr class="fw-bold">
            <td>Balance due</td>
            <td class="text-end"><?= e($money($cancelled ? 0 : $balance)) ?></td>
          </tr><?php endif; ?>
      </table>
    </div>
  </div>
</section>
<?php if ($type === 'invoice' && $auth->can('payments.view')): ?>
  <section class="panel">
    <h2>Payment history</h2>
    <?php if (!$payments): ?><div class="empty"><i class="bi bi-cash-coin"></i>No payments recorded yet.</div><?php endif; ?>
    <?php foreach ($payments as $p): ?>
      <div class="list-row">
        <div class="text-break"><span class="fw-semibold"><?= e($money($p['amount'])) ?></span> · <?= e(PaymentService::METHODS[$p['method']] ?? $p['method']) ?>
          <small class="d-block"><?= e(date('d M Y', strtotime($p['payment_date']))) ?><?= $p['transaction_id'] ? ' · Txn ' . e($p['transaction_id']) : '' ?> · <?= e($p['recorded_name'] ?? '') ?><?= $p['notes'] ? ' · ' . e($p['notes']) : '' ?></small>
        </div>
        <div class="text-nowrap"><?php if ($auth->can('payments.edit')): ?><a class="btn btn-sm btn-light" href="<?= url('modules/payments/form.php?id=' . $p['id']) ?>" title="Edit"><i class="bi bi-pencil"></i></a><?php endif; ?>
          <?php if ($auth->can('payments.delete')): ?><form method="post" class="d-inline js-confirm" data-title="Delete this payment?" action="<?= url('modules/payments/index.php') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $p['id'] ?>"><input type="hidden" name="back" value="<?= $id ?>"><button class="btn btn-sm btn-light text-danger" title="Delete"><i class="bi bi-trash"></i></button></form><?php endif; ?></div>
      </div>
    <?php endforeach; ?>
  </section>
<?php endif; ?>
<?php require ROOT . '/includes/footer.php';

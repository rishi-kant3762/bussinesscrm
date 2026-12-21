<?php
require __DIR__ . '/_init.php';
$auth->require('payments.view');

if (is_post() && post('action') === 'delete') {
    $auth->require('payments.delete');
    csrf_verify();
    if ($p = $payments->find((int) post('id'))) { $payments->delete($p); flash('success', 'Payment deleted.'); } else flash('error', 'Payment not found.');
    redirect(ctype_digit(post('back')) && post('back') !== '' ? 'modules/invoices/view.php?id=' . (int) post('back') : 'modules/payments/index.php');
}
$f = ['q' => query_string('q'), 'method' => query_string('method'), 'from' => query_string('from'), 'to' => query_string('to')];
[$from, $args] = $payments->from($f);
$p = paginate($db, 'p.*, i.invoice_number, i.total, i.payment_status, c.full_name customer_name, u.full_name recorded_name', $from, $args, 'p.payment_date DESC, p.id DESC');
$sum = $payments->summary();

$pageTitle = 'Payments';
require ROOT . '/includes/header.php'; ?>
<?php if ($auth->can('payments.create')): ?><a class="btn btn-primary mb-3" href="<?= url('modules/payments/form.php') ?>"><i class="bi bi-plus-lg me-1"></i>Record Payment</a><?php endif; ?>
<div class="stat-grid mb-3">
  <?php foreach (['Total invoiced' => [$sum['invoiced'], 'receipt'], 'Received' => [$sum['received'], 'cash-coin'], 'Pending amount' => [$sum['pending'], 'hourglass-split']] as $l => [$v, $i]): ?>
    <div class="stat"><div><span><?= $l ?></span><strong><?= e($money($v)) ?></strong></div><i class="bi bi-<?= $i ?>"></i></div><?php endforeach; ?>
</div>
<div class="panel">
  <form class="row g-2 mb-3">
    <div class="col-md-3"><input class="form-control" name="q" value="<?= e($f['q']) ?>" placeholder="Invoice, customer or transaction ID"></div>
    <div class="col-6 col-md-2"><select class="form-select" name="method" aria-label="Method"><option value="">All methods</option>
      <?php foreach (PaymentService::METHODS as $v => $l): ?><option value="<?= $v ?>" <?= $f['method'] === $v ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-2"><input class="form-control" type="date" name="from" value="<?= e($f['from']) ?>" aria-label="From date"></div>
    <div class="col-6 col-md-2"><input class="form-control" type="date" name="to" value="<?= e($f['to']) ?>" aria-label="To date"></div>
    <div class="col-auto"><button class="btn btn-primary">Filter</button> <a class="btn btn-light" href="<?= url('modules/payments/index.php') ?>">Reset</a></div>
  </form>
  <?php if (!$p['rows']): ?><div class="empty"><i class="bi bi-cash-coin"></i>No payments found.</div><?php else: ?>
  <div class="table-responsive"><table class="table table-hover align-middle">
    <thead><tr><th>Date</th><th>Invoice</th><th>Customer</th><th>Method</th><th>Transaction ID</th><th class="text-end">Amount</th><th>Invoice status</th><th>Actions</th></tr></thead><tbody>
    <?php foreach ($p['rows'] as $r): ?>
      <tr><td class="text-nowrap"><?= e(date('d M Y', strtotime($r['payment_date']))) ?></td>
        <td><?php if ($auth->can('invoices.view')): ?><a class="fw-semibold" href="<?= url('modules/invoices/view.php?id=' . $r['invoice_id']) ?>"><?= e($r['invoice_number']) ?></a><?php else: ?><?= e($r['invoice_number']) ?><?php endif; ?></td>
        <td><?= e($r['customer_name']) ?></td><td><?= e(PaymentService::METHODS[$r['method']] ?? $r['method']) ?></td><td class="text-break"><?= e($r['transaction_id']) ?: '—' ?></td>
        <td class="text-end"><?= e($money($r['amount'])) ?></td>
        <td><span class="badge <?= ['paid' => 'text-bg-success', 'partial' => 'text-bg-info', 'unpaid' => 'text-bg-warning', 'cancelled' => 'text-bg-secondary'][$r['payment_status']] ?>"><?= ucfirst($r['payment_status']) ?></span></td>
        <td class="text-nowrap"><?php if ($auth->can('payments.edit')): ?><a class="btn btn-sm btn-light" href="<?= url('modules/payments/form.php?id=' . $r['id']) ?>" title="Edit"><i class="bi bi-pencil"></i></a><?php endif; ?>
          <?php if ($auth->can('payments.delete')) action_button('delete', (int) $r['id'], 'trash', 'Delete', 'Delete this payment?', 'btn-light text-danger'); ?></td></tr>
    <?php endforeach; ?></tbody></table></div>
  <?php pager($p); endif; ?>
</div>
<?php require ROOT . '/includes/footer.php';

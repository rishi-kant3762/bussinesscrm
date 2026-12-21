<?php
require __DIR__ . '/_init.php';
$id = (int) ($_GET['id'] ?? 0);
$auth->require($id ? 'payments.edit' : 'payments.create');
$pay = null;
if ($id && !($pay = $payments->find($id))) { flash('error', 'Payment not found.'); redirect('modules/payments/index.php'); }

$data = $pay ? array_map('strval', $pay) : ['invoice_id' => (string) ((int) ($_GET['invoice_id'] ?? 0) ?: ''), 'amount' => '', 'method' => 'bank_transfer',
        'transaction_id' => '', 'payment_date' => date('Y-m-d'), 'notes' => ''];
$errors = [];
if (is_post()) {
    csrf_verify();
    [$data, $errors] = $payments->validate($pay ? $_POST + ['invoice_id' => (string) $pay['invoice_id']] : $_POST);
    if ($pay) $data['invoice_id'] = (string) $pay['invoice_id'];
    if (!$errors) {
        [$newId, $errors] = $payments->save($data, $pay);
        if (!$errors) {
            $invoiceId = (int) $data['invoice_id'];
            flash('success', 'Payment saved.');
            redirect('modules/invoices/view.php?id=' . $invoiceId);
        }
    }
}
$open = $payments->openInvoices((int) ($pay['invoice_id'] ?? 0));
$err = fn(string $k) => isset($errors[$k]) ? '<div class="invalid-feedback d-block">' . e($errors[$k]) . '</div>' : '';
$bad = fn(string $k) => isset($errors[$k]) ? ' is-invalid' : '';

$pageTitle = $pay ? 'Edit Payment' : 'Record Payment';
$styles = ['assets/vendor/select2/select2.min.css'];
$scripts = ['assets/vendor/select2/select2.min.js', 'assets/js/payments.js'];
require ROOT . '/includes/header.php'; ?>
<form method="post" class="panel" style="max-width:760px" novalidate>
  <?= csrf_field() ?>
  <?php if ($pay): ?><div class="alert alert-info">Amount is checked against what is still pending on the invoice.</div><?php endif; ?>
  <div class="row g-3 mb-3">
    <div class="col-12"><label class="form-label" for="invoice_id">Invoice</label>
      <select class="form-select js-select<?= $bad('invoice_id') ?>" id="invoice_id" name="invoice_id" <?= $pay ? 'disabled' : '' ?>><option value="">— Search invoice —</option>
        <?php foreach ($open as $i): ?><option value="<?= $i['id'] ?>" data-pending="<?= e(max(0, round($i['pending'], 2))) ?>" <?= $data['invoice_id'] === (string) $i['id'] ? 'selected' : '' ?>><?= e($i['invoice_number'] . ' · ' . $i['full_name'] . ' · total ' . $money($i['total']) . ' · pending ' . $money($i['pending'])) ?></option><?php endforeach; ?></select>
      <?= $err('invoice_id') ?><small class="text-secondary" id="pendingHint"></small></div>
    <div class="col-md-4"><label class="form-label" for="amount">Amount</label><input class="form-control<?= $bad('amount') ?>" id="amount" name="amount" type="number" step="0.01" min="0" value="<?= e($data['amount']) ?>"><?= $err('amount') ?></div>
    <div class="col-md-4"><label class="form-label" for="method">Payment method</label><select class="form-select<?= $bad('method') ?>" id="method" name="method">
      <?php foreach (PaymentService::METHODS as $v => $l): ?><option value="<?= $v ?>" <?= $data['method'] === $v ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select><?= $err('method') ?></div>
    <div class="col-md-4"><label class="form-label" for="payment_date">Payment date</label><input class="form-control<?= $bad('payment_date') ?>" id="payment_date" name="payment_date" type="date" max="<?= date('Y-m-d') ?>" value="<?= e($data['payment_date']) ?>"><?= $err('payment_date') ?></div>
    <div class="col-md-6"><label class="form-label" for="transaction_id">Transaction ID (optional)</label><input class="form-control<?= $bad('transaction_id') ?>" id="transaction_id" name="transaction_id" maxlength="100" value="<?= e($data['transaction_id']) ?>"><?= $err('transaction_id') ?></div>
    <div class="col-md-6"><label class="form-label" for="notes">Notes</label><input class="form-control<?= $bad('notes') ?>" id="notes" name="notes" maxlength="255" value="<?= e($data['notes']) ?>"><?= $err('notes') ?></div>
  </div>
  <button class="btn btn-primary">Save Payment</button> <a class="btn btn-light" href="<?= url('modules/payments/index.php') ?>">Cancel</a>
</form>
<?php require ROOT . '/includes/footer.php';

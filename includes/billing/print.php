<?php
require __DIR__ . '/_boot.php';
$auth->require($c['perm'] . '.view');
$doc = $svc->find((int) ($_GET['id'] ?? 0));
if (!$doc) {
  http_response_code(404);
  exit('Not found.');
}
$co = company_info($db);
$addr = implode(', ', array_filter([$doc['customer_address'], $doc['customer_city'], $doc['customer_state']]));
?>
<!doctype html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($doc[$c['number']]) ?></title>
  <link rel="stylesheet" href="<?= url('assets/vendor/bootstrap/bootstrap.min.css') ?>">
  <link rel="stylesheet" href="<?= url('assets/css/print.css') ?>">
</head>

<body>
  <div class="no-print bar"><button class="btn btn-primary" id="printBtn">Print / Save as PDF</button> <a class="btn btn-light" href="<?= url("modules/{$c['dir']}/view.php?id={$doc['id']}") ?>">Back</a></div>
  <div class="sheet">
    <div class="d-flex justify-content-between align-items-start mb-4">
      <div><?php if ($co['logo']): ?><img src="<?= url('assets/uploads/' . $co['logo']) ?>" alt="" style="max-height:60px;max-width:220px" class="mb-2 d-block"><?php endif; ?><h1 class="brand"><?= e($co['name']) ?></h1><?php foreach (array_filter([$co['address'], $co['phone'], $co['email'], $co['website'], $co['gst'] ? 'GST: ' . $co['gst'] : '']) as $l): ?><div class="muted"><?= e($l) ?></div><?php endforeach; ?></div>
      <h2 class="doc-title"><?= e(strtoupper($c['label'])) ?></h2>
    </div>
    <div class="row mb-4">
      <div class="col-6">
        <div class="muted small">BILL TO</div><strong><?= e($doc['customer_name']) ?></strong>
        <?php foreach (array_filter([$doc['customer_company'], $addr, $doc['customer_phone'], $doc['customer_email'], $doc['customer_gst'] ? 'GST: ' . $doc['customer_gst'] : '']) as $l): ?><div><?= e($l) ?></div><?php endforeach; ?>
      </div>
      <div class="col-6">
        <table class="table table-sm table-borderless meta">
          <tr>
            <td class="muted"><?= $c['label'] ?> No.</td>
            <td class="text-end fw-bold"><?= e($doc[$c['number']]) ?></td>
          </tr>
          <tr>
            <td class="muted">Date</td>
            <td class="text-end"><?= e(date('d M Y', strtotime($doc[$c['date']]))) ?></td>
          </tr>
          <?php if ($doc[$c['due']]): ?><tr>
              <td class="muted"><?= $c['dueLabel'] ?></td>
              <td class="text-end"><?= e(date('d M Y', strtotime($doc[$c['due']]))) ?></td>
            </tr><?php endif; ?>
          <tr>
            <td class="muted">Status</td>
            <td class="text-end"><?= e($c['statuses'][$svc->effectiveStatus($doc)]) ?></td>
          </tr>
        </table>
      </div>
    </div>
    <table class="table items">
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
            <td><?= e($it['description']) ?></td>
            <td class="text-end"><?= e(rtrim(rtrim(number_format((float) $it['quantity'], 2), '0'), '.')) ?></td>
            <td class="text-end"><?= e(number_format((float) $it['price'], 2)) ?></td>
            <td class="text-end"><?= e(number_format((float) $it['discount'], 2)) ?></td>
            <td class="text-end"><?= e(rtrim(rtrim(number_format((float) $it['tax_percent'], 2), '0'), '.')) ?>%</td>
            <td class="text-end"><?= e(number_format((float) $it['line_total'], 2)) ?></td>
          </tr><?php endforeach; ?></tbody>
    </table>
    <div class="row">
      <div class="col-7"><?php if ($doc[$c['text']]): ?><strong><?= $c['textLabel'] ?></strong>
          <p class="muted"><?= nl2br(e($doc[$c['text']])) ?></p><?php endif; ?>
      </div>
      <div class="col-5">
        <table class="table table-sm table-borderless totals">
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
          <tr class="grand">
            <td>Total</td>
            <td class="text-end"><?= e($money($doc['total'])) ?></td>
          </tr>
          <?php if ($type === 'invoice'): ?><tr>
              <td>Paid</td>
              <td class="text-end"><?= e($money($doc['paid'])) ?></td>
            </tr>
            <tr class="fw-bold">
              <td>Balance due</td>
              <td class="text-end"><?= e($money($doc['payment_status'] === 'cancelled' ? 0 : max(0, $doc['total'] - $doc['paid']))) ?></td>
            </tr><?php endif; ?>
        </table>
      </div>
    </div>
  </div>
  <script src="<?= url('assets/js/print.js') ?>"></script>
</body>

</html>
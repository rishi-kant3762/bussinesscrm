<?php

/** Shared start-up for quotation / invoice pages. The calling page sets $type first. */
require dirname(__DIR__) . '/bootstrap.php';
require ROOT . '/includes/records.php';
require ROOT . '/includes/BillingService.php';
require ROOT . '/includes/PaymentService.php';
$svc = new BillingService($db, $auth, $type);
$c = $svc->c;
$currency = setting($db, 'currency_symbol', '₹');
$money = fn($v) => $currency . number_format((float) $v, 2);

function billing_badge(BillingService $svc, array $doc): string
{
  $s = $svc->effectiveStatus($doc);
  $cls = [
    'draft' => 'text-bg-secondary',
    'sent' => 'text-bg-primary',
    'accepted' => 'text-bg-success',
    'rejected' => 'text-bg-danger',
    'expired' => 'text-bg-warning',
    'unpaid' => 'text-bg-warning',
    'partial' => 'text-bg-info',
    'paid' => 'text-bg-success',
    'cancelled' => 'text-bg-secondary'
  ][$s] ?? 'text-bg-secondary';
  return '<span class="badge ' . $cls . '">' . e($svc->c['statuses'][$s] ?? $s) . '</span>'
    . ($svc->isOverdue($doc) ? ' <span class="badge text-bg-danger">Overdue</span>' : '');
}

function company_info(PDO $db): array
{
  return [
    'name' => setting($db, 'company_name', 'Business CRM'),
    'address' => setting($db, 'company_address'),
    'phone' => setting($db, 'company_phone'),
    'email' => setting($db, 'company_email'),
    'gst' => setting($db, 'company_gst'),
    'website' => setting($db, 'company_website'),
    'logo' => preg_match('/^logo-[a-f0-9]+\.(png|jpe?g)$/', $l = setting($db, 'company_logo')) ? $l : ''
  ];
}

/** Item rows used by the form and by the JavaScript template. */
function item_row(string $i, array $it, array $services, bool $locked): void
{ ?>
  <tr class="bill-row">
    <td style="min-width:170px"><select class="form-select form-select-sm bill-service" name="items[<?= $i ?>][service_id]" <?= $locked ? 'disabled' : '' ?> aria-label="Service">
        <option value="">Custom item</option>
        <?php foreach ($services as $s): ?><option value="<?= $s['id'] ?>" data-price="<?= e($s['price']) ?>" data-tax="<?= e($s['tax_percent']) ?>" data-name="<?= e($s['name']) ?>" <?= (string) $it['service_id'] === (string) $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?>
      </select></td>
    <td style="min-width:200px"><input class="form-control form-control-sm bill-desc" name="items[<?= $i ?>][description]" value="<?= e($it['description']) ?>" maxlength="255" placeholder="Description" aria-label="Description" <?= $locked ? 'disabled' : '' ?>></td>
    <?php foreach (['quantity' => 'Qty', 'price' => 'Price', 'discount' => 'Discount', 'tax_percent' => 'Tax %'] as $k => $l): ?>
      <td style="width:105px"><input class="form-control form-control-sm text-end bill-<?= $k ?>" name="items[<?= $i ?>][<?= $k ?>]" type="number" step="0.01" min="0" value="<?= e($it[$k]) ?>" aria-label="<?= $l ?>" <?= $locked ? 'disabled' : '' ?>></td>
    <?php endforeach; ?>
    <td class="text-end bill-line" style="width:110px">0.00</td>
    <td><?php if (!$locked): ?><button type="button" class="btn btn-sm btn-light text-danger bill-remove" aria-label="Remove item"><i class="bi bi-x-lg"></i></button><?php endif; ?></td>
  </tr>
<?php }

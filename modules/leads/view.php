<?php
require __DIR__ . '/_init.php';
$auth->require('leads.view');
$lead = $leads->find((int) ($_GET['id'] ?? 0));
if (!$lead) { flash('error', 'Lead not found.'); redirect('modules/leads/index.php'); }
$id = (int) $lead['id'];
$opt = $leads->options();
$customers = new CustomerService($db, $auth);

if (is_post() && post('action') === 'convert') {
    $auth->require('leads.edit');
    csrf_verify();
    flash($leads->autoConvert($id) ? 'success' : 'error', 'Conversion ' . ($customers->match($lead['phone'], $lead['email'], $id) ? 'done.' : 'needs a Qualified or Won lead.'));
    redirect('modules/leads/view.php?id=' . $id);
}

if (is_post()) {
    $auth->require('leads.edit');
    csrf_verify();
    $note = post('note');
    $status = post('status_id');
    $changed = $leads->changeStatus($lead, (int) $status);
    if ($note !== '') {
        $leads->history($id, 'note', mb_substr($note, 0, 2000));
        $changed = true;
    }
    flash($changed ? 'success' : 'info', $changed ? 'Saved.' : 'Nothing to save.');
    redirect('modules/leads/view.php?id=' . $id);
}

$currency = setting($db, 'currency_symbol', '₹');
$details = [
    'Company' => $lead['company_name'], 'Phone' => $lead['phone'], 'WhatsApp' => $lead['whatsapp'], 'Email' => $lead['email'],
    'Website' => $lead['website'], 'Location' => implode(', ', array_filter([$lead['city'], $lead['state'], $lead['country']])),
    'Address' => $lead['address'], 'Interested Service' => $lead['service_name'], 'Lead Source' => $lead['source_name'],
    'Budget' => $lead['budget'] === null ? '' : $currency . number_format((float) $lead['budget'], 2),
    'Priority' => ucfirst($lead['priority']), 'Assigned To' => $lead['assigned_name'] ?? 'Unassigned',
    'Created' => date('d M Y, h:i A', strtotime($lead['created_at'])), 'Description' => $lead['description'],
];
$wa = preg_replace('/\D/', '', (string) ($lead['whatsapp'] ?: $lead['phone']));
if (strlen($wa) === 10) $wa = '91' . $wa;

$pageTitle = $lead['lead_code'];
$scripts = ['assets/js/leads.js'];
require ROOT . '/includes/header.php'; ?>
<div class="panel mb-3 d-flex flex-wrap align-items-center gap-2">
  <div class="me-auto">
    <h2 class="mb-1 fs-5"><?= e($lead['full_name']) ?></h2>
    <span class="badge" style="background:<?= e($lead['status_color']) ?>"><?= e($lead['status_name']) ?></span>
  </div>
  <?php $customer = $customers->match($lead['phone'], $lead['email'], $id); ?>
  <?php if ($customer && !$customer['deleted_at'] && $customers->find((int) $customer['id'])): ?>
    <a class="btn btn-outline-primary" href="<?= url('modules/customers/view.php?id=' . $customer['id']) ?>"><i class="bi bi-people me-1"></i>Customer profile</a>
  <?php elseif (!$customer && $auth->can('leads.edit') && ($lead['status_name'] === 'Qualified' || $lead['status_name'] === 'Won')): ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="convert"><button class="btn btn-outline-primary">Convert to customer</button></form>
  <?php endif; ?>
  <?php if ($auth->can('followups.create')): ?><a class="btn btn-outline-secondary" href="<?= url('modules/followups/form.php?lead_id=' . $id) ?>"><i class="bi bi-calendar-plus me-1"></i>Follow-up</a><?php endif; ?>
  <?php if ($auth->can('deals.create')): ?><a class="btn btn-outline-secondary" href="<?= url('modules/deals/form.php?lead_id=' . $id) ?>"><i class="bi bi-kanban me-1"></i>Create deal</a><?php endif; ?>
  <a class="btn btn-outline-secondary" href="tel:<?= e($lead['phone']) ?>"><i class="bi bi-telephone me-1"></i>Call</a>
  <a class="btn btn-outline-success" href="https://wa.me/<?= e($wa) ?>" target="_blank" rel="noopener noreferrer"><i class="bi bi-whatsapp me-1"></i>WhatsApp</a>
  <?php if ($auth->can('leads.edit')): ?><a class="btn btn-primary" href="<?= url('modules/leads/form.php?id=' . $id) ?>"><i class="bi bi-pencil me-1"></i>Edit</a><?php endif; ?>
  <?php if ($auth->can('leads.delete')): ?>
    <button class="btn btn-outline-danger js-delete-one" data-id="<?= $id ?>" data-ajax="<?= url('modules/leads/ajax.php') ?>" data-back="<?= url('modules/leads/index.php') ?>"><i class="bi bi-trash me-1"></i>Delete</button>
  <?php endif; ?>
</div>
<div class="row g-3">
  <div class="col-lg-5"><section class="panel h-100"><h2>Lead Details</h2>
    <dl class="row mb-0">
      <?php foreach ($details as $label => $value): ?>
        <dt class="col-sm-5 text-secondary fw-normal"><?= $label ?></dt>
        <dd class="col-sm-7 text-break"><?= $value === null || $value === '' ? '—' : nl2br(e($value)) ?></dd>
      <?php endforeach; ?>
    </dl>
  </section></div>
  <div class="col-lg-7"><section class="panel h-100"><h2>Activity History</h2>
    <?php if ($auth->can('leads.edit')): ?>
    <form method="post" class="mb-3">
      <?= csrf_field() ?>
      <textarea class="form-control mb-2" name="note" rows="2" maxlength="2000" placeholder="Add a note (call summary, discussion…)" aria-label="Note"></textarea>
      <div class="d-flex gap-2">
        <select class="form-select w-auto" name="status_id" aria-label="Status">
          <?php foreach ($opt['status_id'] as $v => $l): ?><option value="<?= $v ?>" <?= (int) $lead['status_id'] === $v ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
        </select>
        <button class="btn btn-primary">Save update</button>
      </div>
    </form>
    <?php endif; ?>
    <?php foreach ($leads->activities($id) as $a): ?>
      <div class="list-row"><div class="text-break"><strong><?= nl2br(e($a['description'])) ?></strong>
        <small><?= e(ucfirst($a['type'])) ?> · <?= e($a['full_name']) ?> · <?= e(date('d M Y, h:i A', strtotime($a['created_at']))) ?></small></div></div>
    <?php endforeach; ?>
  </section></div>
</div>
<?php if ($auth->can('followups.view')) followup_panel($db, $auth, 'lead_id', $id); ?>
<?php require ROOT . '/includes/footer.php';

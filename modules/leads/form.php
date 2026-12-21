<?php
require __DIR__ . '/_init.php';
$id = (int) ($_GET['id'] ?? 0);
$auth->require($id ? 'leads.edit' : 'leads.create');
$lead = null;
if ($id && !($lead = $leads->find($id))) { flash('error', 'Lead not found.'); redirect('modules/leads/index.php'); }

$opt = $leads->options();
$data = $lead ?? ['priority' => 'medium', 'country' => 'India', 'assigned_to' => $auth->id()];
$errors = [];
if (is_post()) {
    csrf_verify();
    [$data, $errors] = $leads->validate($_POST, $lead);
    if (!$errors) {
        $db->beginTransaction();
        $newId = $leads->save($data, $lead);
        $db->commit();
        flash('success', $lead ? 'Lead updated.' : 'Lead added.');
        redirect('modules/leads/view.php?id=' . $newId);
    }
}
// Show a previously chosen option even if it was disabled later
foreach (['service_id' => 'service_name', 'source_id' => 'source_name', 'assigned_to' => 'assigned_name'] as $k => $n) {
    if ($lead && $lead[$k] && !isset($opt[$k][$lead[$k]])) $opt[$k][$lead[$k]] = $lead[$n] . ' (inactive)';
}
$groups = [
    'Contact' => ['full_name', 'company_name', 'phone', 'whatsapp', 'email', 'website'],
    'Location' => ['country', 'state', 'city', 'address'],
    'Enquiry' => ['service_id', 'source_id', 'budget', 'priority', 'status_id', 'assigned_to', 'description'],
];
if (!$leads->seesAll()) $groups['Enquiry'] = array_diff($groups['Enquiry'], ['assigned_to']);

$pageTitle = $lead ? 'Edit ' . $lead['lead_code'] : 'Add Lead';
require ROOT . '/includes/header.php'; ?>
<form method="post" novalidate>
  <?= csrf_field() ?>
  <?php if ($errors): ?><div class="alert alert-danger" role="alert">Please correct the highlighted fields.</div><?php endif; ?>
  <?php foreach ($groups as $title => $fields): ?>
  <section class="panel mb-3"><h2><?= $title ?></h2><div class="row g-3">
    <?php foreach ($fields as $f):
        $label = LeadService::FIELDS[$f];
        $val = (string) ($data[$f] ?? '');
        $bad = isset($errors[$f]) ? ' is-invalid' : '';
        $required = in_array($f, ['full_name', 'phone'], true);
        $wide = in_array($f, ['address', 'description'], true); ?>
      <div class="<?= $wide ? 'col-12' : 'col-md-6 col-xl-4' ?>">
        <label class="form-label" for="<?= $f ?>"><?= $label ?><?= $required ? ' <span class="text-danger">*</span>' : '' ?></label>
        <?php if (isset($opt[$f])): ?>
          <select class="form-select<?= $bad ?>" id="<?= $f ?>" name="<?= $f ?>">
            <?php if (!in_array($f, ['priority', 'status_id'], true)): ?><option value="">— Select —</option><?php endif; ?>
            <?php foreach ($opt[$f] as $v => $l): ?><option value="<?= e($v) ?>" <?= $val === (string) $v ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
          </select>
        <?php elseif ($wide): ?>
          <textarea class="form-control<?= $bad ?>" id="<?= $f ?>" name="<?= $f ?>" rows="3"><?= e($val) ?></textarea>
        <?php else: ?>
          <input class="form-control<?= $bad ?>" id="<?= $f ?>" name="<?= $f ?>" value="<?= e($val) ?>"
                 type="<?= $f === 'email' ? 'email' : ($f === 'budget' ? 'number' : 'text') ?>" <?= $f === 'budget' ? 'min="0" step="0.01"' : '' ?> <?= $required ? 'required' : '' ?>>
        <?php endif; ?>
        <?php if ($bad): ?><div class="invalid-feedback d-block"><?= e($errors[$f]) ?></div><?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div></section>
  <?php endforeach; ?>
  <button class="btn btn-primary">Save Lead</button>
  <a class="btn btn-light" href="<?= url($lead ? 'modules/leads/view.php?id=' . $lead['id'] : 'modules/leads/index.php') ?>">Cancel</a>
</form>
<?php require ROOT . '/includes/footer.php';

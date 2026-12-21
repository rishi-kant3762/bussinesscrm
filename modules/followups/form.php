<?php
require __DIR__ . '/_init.php';
$id = (int) ($_GET['id'] ?? 0);
$auth->require($id ? 'followups.edit' : 'followups.create');

$row = null;
if ($id) {
    $s = $db->prepare('SELECT * FROM followups WHERE id = ? AND deleted_at IS NULL' . own_sql($auth, 'assigned_to'));
    $s->execute([$id]);
    if (!($row = $s->fetch())) { flash('error', 'Follow-up not found.'); redirect('modules/followups/index.php'); }
}
// Leads / customers this user may link to (plus the one already linked)
$people = [];
foreach (['lead' => ['leads', "CONCAT(full_name, ' · ', phone)"], 'customer' => ['customers', "CONCAT(full_name, ' · ', phone)"]] as $type => [$table, $label]) {
    if (!$auth->can("$table.view")) continue;
    $keep = (int) ($row["{$type}_id"] ?? 0);
    foreach ($db->query("SELECT id, $label label FROM $table WHERE (deleted_at IS NULL" . own_sql($auth, 'assigned_to') . ") OR id = $keep ORDER BY full_name") as $r) {
        $people["$type:{$r['id']}"] = $r['label'];
    }
}
$users = active_users($db);
$input = fn(?string $dt) => $dt ? date('Y-m-d\TH:i', strtotime($dt)) : '';
$preset = !empty($_GET['lead_id']) ? 'lead:' . (int) $_GET['lead_id'] : (!empty($_GET['customer_id']) ? 'customer:' . (int) $_GET['customer_id'] : '');
$data = [
    'person' => $row ? ($row['customer_id'] ? 'customer:' . $row['customer_id'] : 'lead:' . $row['lead_id']) : $preset,
    'date' => $row ? substr($row['followup_at'], 0, 10) : date('Y-m-d'),
    'time' => $row ? substr($row['followup_at'], 11, 5) : '',
    'call_notes' => $row['call_notes'] ?? '', 'meeting_notes' => $row['meeting_notes'] ?? '',
    'next' => $input($row['next_followup_at'] ?? null), 'status' => $row['status'] ?? 'pending',
    'assigned_to' => (string) ($row['assigned_to'] ?? $auth->id()),
];
$errors = [];
if (is_post()) {
    csrf_verify();
    foreach (array_keys($data) as $k) $data[$k] = post($k);
    if (!$auth->can('records.view_all')) $data['assigned_to'] = (string) ($row['assigned_to'] ?? $auth->id());
    if (!isset($people[$data['person']])) $errors['person'] = 'Choose a lead or customer.';
    $valid = fn(string $v, string $fmt) => ($d = DateTime::createFromFormat($fmt, $v)) && $d->format($fmt) === $v;
    if (!$valid($data['date'], 'Y-m-d')) $errors['date'] = 'Enter the follow-up date.';
    if (!$valid($data['time'], 'H:i')) $errors['time'] = 'Enter the follow-up time.';
    if ($data['next'] !== '' && !$valid($data['next'], 'Y-m-d\TH:i')) $errors['next'] = 'Enter a valid date and time.';
    elseif ($data['next'] !== '' && !$errors && strtotime($data['next']) <= strtotime("{$data['date']} {$data['time']}")) $errors['next'] = 'Must be after this follow-up.';
    if (!in_array($data['status'], ['pending', 'completed', 'cancelled'], true)) $errors['status'] = 'Invalid status.';
    if (!isset($users[$data['assigned_to']]) && $data['assigned_to'] !== (string) ($row['assigned_to'] ?? '')) $errors['assigned_to'] = 'Choose an employee.';
    foreach (['call_notes', 'meeting_notes'] as $k) if (mb_strlen($data[$k]) > 5000) $errors[$k] = 'Too long.';

    if (!$errors) {
        [$type, $pid] = explode(':', $data['person']);
        $leadId = $type === 'lead' ? (int) $pid : null;
        $customerId = $type === 'customer' ? (int) $pid : null;
        $next = $data['next'] !== '' ? str_replace('T', ' ', $data['next']) . ':00' : null;
        $values = [$leadId, $customerId, $data['assigned_to'] ?: null, "{$data['date']} {$data['time']}:00",
                   $data['call_notes'] ?: null, $data['meeting_notes'] ?: null, $next, $data['status']];
        $columns = 'lead_id, customer_id, assigned_to, followup_at, call_notes, meeting_notes, next_followup_at, status';
        $db->beginTransaction();
        if ($row) {
            $db->prepare('UPDATE followups SET ' . str_replace(', ', ' = ?, ', $columns) . ' = ? WHERE id = ?')->execute([...$values, $id]);
        } else {
            $db->prepare("INSERT INTO followups ($columns) VALUES (?,?,?,?,?,?,?,?)")->execute($values);
        }
        // A new "next follow-up" date creates the next pending reminder
        if ($next && $next !== ($row['next_followup_at'] ?? null)) {
            $db->prepare('INSERT INTO followups (lead_id, customer_id, assigned_to, followup_at) VALUES (?,?,?,?)')
               ->execute([$leadId, $customerId, $data['assigned_to'] ?: null, $next]);
        }
        $text = 'Follow-up ' . ($row ? 'updated' : 'added') . ' for ' . $people[$data['person']];
        log_activity($db, $auth->id(), 'followup_save', $text);
        if ($leadId) {
            $db->prepare("INSERT INTO lead_activities (lead_id, user_id, type, description) VALUES (?,?,'followup',?)")->execute([$leadId, $auth->id(), $text]);
        }
        $db->commit();
        flash('success', 'Follow-up saved.');
        redirect('modules/followups/index.php');
    }
}
if ($row && $row['assigned_to'] && !isset($users[$row['assigned_to']])) $users[$row['assigned_to']] = 'Inactive employee';
$pageTitle = $row ? 'Edit Follow-up' : 'Add Follow-up';
$styles = ['assets/vendor/select2/select2.min.css'];
$scripts = ['assets/vendor/select2/select2.min.js'];
require ROOT . '/includes/header.php';
$err = fn(string $k) => isset($errors[$k]) ? '<div class="invalid-feedback d-block">' . e($errors[$k]) . '</div>' : ''; ?>
<form method="post" class="panel" style="max-width:820px">
  <?= csrf_field() ?>
  <div class="row g-3 mb-3">
    <div class="col-12"><label class="form-label" for="person">Lead / Customer</label>
      <select class="form-select js-select" id="person" name="person" required><option value="">— Search —</option>
        <?php foreach (['lead' => 'Leads', 'customer' => 'Customers'] as $type => $group): ?><optgroup label="<?= $group ?>">
          <?php foreach ($people as $v => $l): if (!str_starts_with($v, "$type:")) continue; ?><option value="<?= $v ?>" <?= $data['person'] === $v ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
        </optgroup><?php endforeach; ?>
      </select><?= $err('person') ?></div>
    <div class="col-sm-6"><label class="form-label" for="date">Follow-up date</label><input class="form-control" type="date" id="date" name="date" value="<?= e($data['date']) ?>" required><?= $err('date') ?></div>
    <div class="col-sm-6"><label class="form-label" for="time">Follow-up time</label><input class="form-control" type="time" id="time" name="time" value="<?= e($data['time']) ?>" required><?= $err('time') ?></div>
    <div class="col-md-6"><label class="form-label" for="call_notes">Call notes</label><textarea class="form-control" id="call_notes" name="call_notes" rows="3"><?= e($data['call_notes']) ?></textarea><?= $err('call_notes') ?></div>
    <div class="col-md-6"><label class="form-label" for="meeting_notes">Meeting notes</label><textarea class="form-control" id="meeting_notes" name="meeting_notes" rows="3"><?= e($data['meeting_notes']) ?></textarea><?= $err('meeting_notes') ?></div>
    <div class="col-md-4"><label class="form-label" for="next">Next follow-up</label><input class="form-control" type="datetime-local" id="next" name="next" value="<?= e($data['next']) ?>"><?= $err('next') ?></div>
    <div class="col-md-4"><label class="form-label" for="status">Status</label><select class="form-select" id="status" name="status">
      <?php foreach (['pending', 'completed', 'cancelled'] as $v): ?><option value="<?= $v ?>" <?= $data['status'] === $v ? 'selected' : '' ?>><?= ucfirst($v) ?></option><?php endforeach; ?></select><?= $err('status') ?></div>
    <?php if ($auth->can('records.view_all')): ?>
    <div class="col-md-4"><label class="form-label" for="assigned_to">Assigned employee</label><select class="form-select" id="assigned_to" name="assigned_to">
      <?php foreach ($users as $v => $l): ?><option value="<?= $v ?>" <?= $data['assigned_to'] === (string) $v ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select><?= $err('assigned_to') ?></div>
    <?php endif; ?>
  </div>
  <button class="btn btn-primary">Save Follow-up</button> <a class="btn btn-light" href="<?= url('modules/followups/index.php') ?>">Cancel</a>
</form>
<?php require ROOT . '/includes/footer.php';

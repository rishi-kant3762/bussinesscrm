<?php
require __DIR__ . '/_init.php';
$auth->require('customers.view');
$c = $customers->find((int) ($_GET['id'] ?? 0));
if (!$c) { flash('error', 'Customer not found.'); redirect('modules/customers/index.php'); }
$id = (int) $c['id'];
$docDir = ROOT . '/storage/documents';
$types = ['pdf' => ['application/pdf'], 'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png'],
          'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
          'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip']];

if (is_post()) {
    $auth->require('customers.edit');
    csrf_verify();
    $action = post('action');
    if ($action === 'note') {
        if (($note = post('notes')) !== '' && mb_strlen($note) <= 5000 || $note === '') {
            $customers->update($id, ['notes' => $note ?: null], 'Notes updated ');
            flash('success', 'Notes saved.');
        } else flash('error', 'Notes are too long (5000 characters maximum).');
    } elseif ($action === 'upload') {
        $f = $_FILES['document'] ?? null;
        $ext = strtolower(pathinfo((string) ($f['name'] ?? ''), PATHINFO_EXTENSION));
        $ok = $f && $f['error'] === UPLOAD_ERR_OK && is_uploaded_file($f['tmp_name']) && $f['size'] <= 5 * 1024 * 1024 && isset($types[$ext]);
        $mime = $ok ? (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) : '';
        if (!$ok || !in_array($mime, $types[$ext], true)) {
            flash('error', 'Upload a PDF, JPG, PNG, DOCX or XLSX file up to 5 MB.');
        } else {
            if (!is_dir($docDir)) mkdir($docDir, 0750, true);
            $stored = bin2hex(random_bytes(16)) . '.' . $ext;      // never use the visitor's file name on disk
            if (!move_uploaded_file($f['tmp_name'], "$docDir/$stored")) throw new RuntimeException('Cannot write to storage/documents');
            $name = mb_substr(basename($f['name']), -200);
            $db->prepare('INSERT INTO documents (customer_id, original_name, stored_name, mime_type, size_bytes, uploaded_by) VALUES (?,?,?,?,?,?)')
               ->execute([$id, $name, $stored, $mime, $f['size'], $auth->id()]);
            $customers->log($id, 'document_added', 'Document uploaded: ' . $name);
            flash('success', 'Document uploaded.');
        }
    } elseif ($action === 'delete_doc') {
        $s = $db->prepare('UPDATE documents SET deleted_at = NOW() WHERE id = ? AND customer_id = ? AND deleted_at IS NULL');
        $s->execute([(int) post('id'), $id]);
        if ($s->rowCount()) { $customers->log($id, 'document_deleted', 'Document removed'); flash('success', 'Document removed.'); }
    }
    redirect('modules/customers/view.php?id=' . $id);
}

$query = function (string $sql, array $args) use ($db): array { $s = $db->prepare($sql); $s->execute($args); return $s->fetchAll(); };
$docs = $query('SELECT * FROM documents WHERE customer_id = ? AND deleted_at IS NULL ORDER BY id DESC', [$id]);
$enquiries = $auth->can('leads.view') ? $query('SELECT l.id, l.lead_code, l.created_at, s.name status, s.color, sv.name service FROM leads l
    JOIN lead_statuses s ON s.id = l.status_id LEFT JOIN services sv ON sv.id = l.service_id
    WHERE l.deleted_at IS NULL AND (l.id = ? OR l.phone = ? OR (l.email IS NOT NULL AND l.email = ?))' . own_sql($auth, 'l.assigned_to') . ' ORDER BY l.id DESC',
    [(int) $c['lead_id'], $c['phone'], $c['email']]) : [];
$purchases = $auth->can('invoices.view') ? $query('SELECT id, invoice_number, invoice_date, total, payment_status FROM invoices WHERE customer_id = ? AND deleted_at IS NULL ORDER BY id DESC', [$id]) : null;
$history = $query("SELECT a.description, a.created_at, u.full_name FROM activity_logs a LEFT JOIN users u ON u.id = a.user_id
    WHERE a.entity_type = 'customer' AND a.entity_id = ? ORDER BY a.id DESC LIMIT 50", [$id]);
$currency = setting($db, 'currency_symbol', '₹');

$pageTitle = 'Customer Profile';
require ROOT . '/includes/header.php'; ?>
<div class="panel mb-3 d-flex flex-wrap align-items-center gap-2">
  <div class="me-auto"><h2 class="mb-0 fs-5"><?= e($c['full_name']) ?></h2><small class="text-secondary"><?= e($c['company_name']) ?></small></div>
  <?php if ($auth->can('quotations.create')): ?><a class="btn btn-outline-secondary" href="<?= url('modules/quotations/form.php?customer_id=' . $id) ?>"><i class="bi bi-file-earmark-text me-1"></i>Quotation</a><?php endif; ?>
  <?php if ($auth->can('invoices.create')): ?><a class="btn btn-outline-secondary" href="<?= url('modules/invoices/form.php?customer_id=' . $id) ?>"><i class="bi bi-receipt me-1"></i>Invoice</a><?php endif; ?>
  <?php if ($auth->can('deals.create')): ?><a class="btn btn-outline-secondary" href="<?= url('modules/deals/form.php?customer_id=' . $id) ?>"><i class="bi bi-kanban me-1"></i>Create deal</a><?php endif; ?>
  <a class="btn btn-outline-secondary" href="tel:<?= e($c['phone']) ?>"><i class="bi bi-telephone me-1"></i>Call</a>
  <?php if ($auth->can('followups.create')): ?><a class="btn btn-outline-secondary" href="<?= url('modules/followups/form.php?customer_id=' . $id) ?>"><i class="bi bi-calendar-plus me-1"></i>Follow-up</a><?php endif; ?>
  <?php if ($auth->can('customers.edit')): ?><a class="btn btn-primary" href="<?= url('modules/customers/form.php?id=' . $id) ?>"><i class="bi bi-pencil me-1"></i>Edit</a><?php endif; ?>
</div>
<div class="row g-3">
  <div class="col-lg-6"><section class="panel h-100"><h2>Contact & Company Details</h2><dl class="row mb-0">
    <?php foreach (CustomerService::FIELDS as $f => $label): if (in_array($f, ['full_name', 'notes'], true)) continue;
        $v = $f === 'assigned_to' ? $c['assigned_name'] : $c[$f]; ?>
      <dt class="col-sm-5 text-secondary fw-normal"><?= $label ?></dt><dd class="col-sm-7 text-break"><?= $v ? nl2br(e($v)) : '—' ?></dd>
    <?php endforeach; ?>
  </dl></section></div>
  <div class="col-lg-6"><section class="panel h-100"><h2>Customer Notes</h2>
    <?php if ($auth->can('customers.edit')): ?>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="note">
        <textarea class="form-control mb-2" name="notes" rows="9" maxlength="5000" aria-label="Notes"><?= e($c['notes']) ?></textarea>
        <button class="btn btn-primary">Save notes</button></form>
    <?php else: ?><p><?= $c['notes'] ? nl2br(e($c['notes'])) : 'No notes.' ?></p><?php endif; ?>
  </section></div>

  <div class="col-lg-6"><section class="panel h-100"><h2>Previous Enquiries</h2>
    <?php if (!$enquiries): ?><div class="empty"><i class="bi bi-person-lines-fill"></i>No linked enquiries.</div><?php endif; ?>
    <?php foreach ($enquiries as $l): ?>
      <div class="list-row"><div><a class="fw-semibold" href="<?= url('modules/leads/view.php?id=' . $l['id']) ?>"><?= e($l['lead_code']) ?></a>
        <small class="d-block"><?= e($l['service'] ?? 'Service not set') ?> · <?= e(date('d M Y', strtotime($l['created_at']))) ?></small></div>
        <span class="badge" style="background:<?= e($l['color']) ?>"><?= e($l['status']) ?></span></div>
    <?php endforeach; ?>
  </section></div>
  <?php if ($purchases !== null): ?>
  <div class="col-lg-6"><section class="panel h-100"><h2>Purchase History</h2>
    <?php if (!$purchases): ?><div class="empty"><i class="bi bi-receipt"></i>No invoices yet.</div><?php endif; ?>
    <?php foreach ($purchases as $i): ?>
      <div class="list-row"><div><a class="fw-semibold" href="<?= url('modules/invoices/view.php?id=' . $i['id']) ?>"><?= e($i['invoice_number']) ?></a><small><?= e(date('d M Y', strtotime($i['invoice_date']))) ?> · <?= e(ucfirst($i['payment_status'])) ?></small></div>
        <strong><?= e($currency . number_format((float) $i['total'], 2)) ?></strong></div>
    <?php endforeach; ?>
  </section></div>
  <?php endif; ?>

  <div class="col-lg-6"><section class="panel h-100"><h2>Documents</h2>
    <?php if ($auth->can('customers.edit')): ?>
      <form method="post" enctype="multipart/form-data" class="d-flex gap-2 mb-2"><?= csrf_field() ?><input type="hidden" name="action" value="upload">
        <input class="form-control" type="file" name="document" accept=".pdf,.jpg,.jpeg,.png,.docx,.xlsx" required aria-label="Document">
        <button class="btn btn-primary">Upload</button></form>
      <p class="small text-secondary">PDF, JPG, PNG, DOCX, XLSX · max 5 MB</p>
    <?php endif; ?>
    <?php if (!$docs): ?><div class="empty"><i class="bi bi-folder2-open"></i>No documents.</div><?php endif; ?>
    <?php foreach ($docs as $d): ?>
      <div class="list-row"><div class="text-break"><a href="<?= url('modules/customers/document.php?id=' . $d['id']) ?>"><?= e($d['original_name']) ?></a>
        <small class="d-block"><?= number_format($d['size_bytes'] / 1024, 1) ?> KB · <?= e(date('d M Y', strtotime($d['created_at']))) ?></small></div>
        <?php if ($auth->can('customers.edit')) action_button('delete_doc', (int) $d['id'], 'trash', 'Remove', 'Remove this document?', 'btn-light text-danger'); ?></div>
    <?php endforeach; ?>
  </section></div>
  <div class="col-lg-6"><section class="panel h-100"><h2>Customer History</h2>
    <?php if (!$history): ?><div class="empty"><i class="bi bi-clock-history"></i>No history yet.</div><?php endif; ?>
    <?php foreach ($history as $h): ?>
      <div class="list-row"><div class="text-break"><strong><?= e($h['description']) ?></strong><small><?= e($h['full_name']) ?> · <?= e(date('d M Y, h:i A', strtotime($h['created_at']))) ?></small></div></div>
    <?php endforeach; ?>
  </section></div>
</div>
<?php if ($auth->can('followups.view')) followup_panel($db, $auth, 'customer_id', $id); ?>
<?php require ROOT . '/includes/footer.php';

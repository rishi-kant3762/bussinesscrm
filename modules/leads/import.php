<?php
require __DIR__ . '/_init.php';
require ROOT . '/includes/Spreadsheet.php';
$auth->require('leads.create');

$columns = array_diff_key(LeadService::FIELDS, ['assigned_to' => 1]);
if (isset($_GET['sample'])) {
    Spreadsheet::downloadCsv('lead-import-template', [array_values($columns)]);
}

$error = null;
$result = null;
if (is_post()) {
    csrf_verify();
    $file = $_FILES['file'] ?? null;
    $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    try {
        if (!$file || $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) throw new RuntimeException('Choose a file to upload.');
        if ($file['size'] > 2 * 1024 * 1024) throw new RuntimeException('Maximum file size is 2 MB.');
        if (!in_array($ext, ['csv', 'xlsx'], true)) throw new RuntimeException('Only .csv and .xlsx files are allowed.');

        $rows = Spreadsheet::read($file['tmp_name'], $ext);
        if (count($rows) < 2) throw new RuntimeException('The file has no data rows.');
        if (count($rows) > 1001) throw new RuntimeException('Import up to 1000 leads at a time.');

        $labels = [];
        foreach ($columns as $k => $l) $labels[strtolower($l)] = $k;
        $map = [];
        foreach (array_shift($rows) as $i => $head) if (isset($labels[strtolower($head)])) $map[$i] = $labels[strtolower($head)];
        if (!in_array('full_name', $map, true) || !in_array('phone', $map, true)) {
            throw new RuntimeException('The first row must contain "Full Name" and "Phone Number" columns. Use the template.');
        }

        $opt = $leads->options();
        $byName = [];
        foreach (['service_id', 'source_id', 'status_id'] as $k) $byName[$k] = array_change_key_case(array_flip($opt[$k]));

        $result = ['added' => 0, 'skipped' => []];
        $db->beginTransaction();
        foreach ($rows as $n => $row) {
            $input = [];
            foreach ($map as $i => $field) $input[$field] = $row[$i] ?? '';
            foreach ($byName as $k => $names) {
                if (($input[$k] ?? '') !== '') $input[$k] = (string) ($names[mb_strtolower($input[$k])] ?? 'unknown');
            }
            if (!$leads->seesAll()) $input['assigned_to'] = (string) $auth->id();
            [$data, $errors] = $leads->validate($input);
            if ($errors) {
                $result['skipped'][] = 'Row ' . ($n + 2) . ': ' . implode(' ', $errors);
                continue;
            }
            $leads->save($data, null, 'imported');
            $result['added']++;
        }
        $db->commit();
        if ($result['added']) (new NotificationService($db, $auth))->importDone($result['added']);
    } catch (RuntimeException $ex) {
        if ($ex instanceof PDOException) throw $ex;
        $error = $ex->getMessage();
    }
}

$pageTitle = 'Import Leads';
require ROOT . '/includes/header.php'; ?>
<div class="panel" style="max-width:720px">
  <?php if ($error): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>
  <?php if ($result): ?>
    <div class="alert alert-<?= $result['added'] ? 'success' : 'warning' ?>"><?= $result['added'] ?> lead(s) imported, <?= count($result['skipped']) ?> skipped.</div>
    <?php if ($result['skipped']): ?><ul class="small text-danger import-errors"><?php foreach ($result['skipped'] as $s): ?><li><?= e($s) ?></li><?php endforeach; ?></ul><?php endif; ?>
  <?php endif; ?>
  <p>Upload a <strong>.csv</strong> or <strong>.xlsx</strong> file (first sheet, max 1000 rows, 2 MB). <strong>Full Name</strong> and <strong>Phone Number</strong> are required.
     Service, Source and Status names must match the ones in the CRM. Duplicate phone/email rows are skipped.</p>
  <p><a href="?sample=1"><i class="bi bi-download me-1"></i>Download template</a></p>
  <form method="post" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <input class="form-control mb-3" type="file" name="file" accept=".csv,.xlsx" required aria-label="File">
    <button class="btn btn-primary">Import</button>
    <a class="btn btn-light" href="<?= url('modules/leads/index.php') ?>">Back to leads</a>
  </form>
</div>
<?php require ROOT . '/includes/footer.php';

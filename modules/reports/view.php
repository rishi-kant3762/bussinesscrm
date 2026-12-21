<?php
require dirname(__DIR__, 2) . '/includes/report_boot.php';
$key = query_string('r');
if (!isset(ReportService::REPORTS[$key])) { redirect('modules/reports/index.php'); }

$isDate = fn(string $v) => $v === '' || (($d = DateTime::createFromFormat('Y-m-d', $v)) && $d->format('Y-m-d') === $v);
if (array_key_exists('from', $_GET) || array_key_exists('to', $_GET)) { $from = query_string('from'); $to = query_string('to'); }
else { $from = $key === 'pending-payments' ? '' : date('Y-m-01'); $to = $key === 'pending-payments' ? '' : date('Y-m-d'); }
$error = null;
if (!$isDate($from) || !$isDate($to)) { $error = 'Enter valid dates.'; $from = $to = ''; }
elseif ($from !== '' && $to !== '' && $from > $to) { $error = 'The "from" date cannot be after the "to" date.'; $from = $to = ''; }

$report = (new ReportService($db))->run($key, $from, $to);
$currency = setting($db, 'currency_symbol', '₹');
$period = $from === '' && $to === '' ? 'All dates' : ($from !== '' ? date('d M Y', strtotime($from)) : 'Start') . ' to ' . ($to !== '' ? date('d M Y', strtotime($to)) : 'today');
$cols = $report['columns'];

if (in_array($export = query_string('export'), ['xlsx', 'pdf'], true)) {
    log_activity($db, $auth->id(), 'report_export', $report['title'] . ' exported (' . $export . ')');
    $slug = $key . '-' . date('Y-m-d');
    if ($export === 'pdf') {
        require ROOT . '/includes/ReportPdf.php';
        $pdf = ReportPdf::build($report, setting($db, 'company_name', 'Business CRM'), $period, $currency);
        header('Content-Type: application/pdf');
        header("Content-Disposition: attachment; filename=\"$slug.pdf\"");
        header('Content-Length: ' . strlen($pdf));
        exit($pdf);
    }
    require ROOT . '/includes/Spreadsheet.php';
    $out = [array_column($cols, 0)];
    foreach (array_merge($report['rows'], $report['totals'] ? [$report['totals']] : []) as $row) {
        $line = [];
        foreach ($cols as $i => [, $type]) {
            $v = $row[$i];
            $line[] = $v === '' || $v === null ? '' : (in_array($type, ['int', 'money'], true) ? (is_float($v) || is_int($v) ? $v : (float) $v)
                    : ReportService::format($v, $type));
        }
        $out[] = $line;
    }
    if (class_exists('ZipArchive')) Spreadsheet::downloadXlsx($slug, $out);
    Spreadsheet::downloadCsv($slug, $out);
}
$query = fn(array $extra) => '?' . e(http_build_query(['r' => $key, 'from' => $from, 'to' => $to] + $extra));

$pageTitle = $report['title'];
require ROOT . '/includes/header.php'; ?>
<div class="panel mb-3">
  <?php if ($error): ?><div class="alert alert-danger py-2" role="alert"><?= e($error) ?></div><?php endif; ?>
  <form class="row g-2 align-items-end"><input type="hidden" name="r" value="<?= e($key) ?>">
    <div class="col-6 col-md-3"><label class="form-label small mb-1" for="from">From</label><input class="form-control" type="date" id="from" name="from" value="<?= e($from) ?>"></div>
    <div class="col-6 col-md-3"><label class="form-label small mb-1" for="to">To</label><input class="form-control" type="date" id="to" name="to" value="<?= e($to) ?>"></div>
    <div class="col-auto"><button class="btn btn-primary">Apply</button> <a class="btn btn-light" href="?r=<?= e($key) ?>&from=&to=">All dates</a></div>
    <div class="col-auto ms-md-auto"><a class="btn btn-outline-secondary" href="<?= $query(['export' => 'xlsx']) ?>"><i class="bi bi-file-earmark-excel me-1"></i>Excel</a>
      <a class="btn btn-outline-secondary" href="<?= $query(['export' => 'pdf']) ?>"><i class="bi bi-file-earmark-pdf me-1"></i>PDF</a></div>
  </form>
  <small class="text-secondary d-block mt-2"><?= e($period) ?> · amounts in <?= e($currency) ?> · <a href="<?= url('modules/reports/index.php') ?>">All reports</a></small>
</div>
<div class="panel">
  <?php if (!$report['rows']): ?><div class="empty"><i class="bi bi-bar-chart"></i>No data for this period.</div><?php else: ?>
  <div class="table-responsive"><table class="table table-hover align-middle report-table">
    <thead><tr><?php foreach ($cols as [$label, $type]): ?><th class="<?= $type === 'text' ? '' : 'text-end' ?>"><?= e($label) ?></th><?php endforeach; ?></tr></thead>
    <tbody><?php foreach ($report['rows'] as $row): ?><tr><?php foreach ($cols as $i => [, $type]): ?><td class="<?= $type === 'text' ? '' : 'text-end' ?>"><?= e(ReportService::format($row[$i], $type)) ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody>
    <?php if ($report['totals']): ?><tfoot><tr><?php foreach ($cols as $i => [, $type]): ?><td class="<?= $type === 'text' ? '' : 'text-end' ?>"><?= e(ReportService::format($report['totals'][$i], $type)) ?></td><?php endforeach; ?></tr></tfoot><?php endif; ?>
  </table></div>
  <small class="text-secondary"><?= count($report['rows']) ?> row(s)</small>
  <?php endif; ?>
</div>
<?php require ROOT . '/includes/footer.php';

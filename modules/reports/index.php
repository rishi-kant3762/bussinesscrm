<?php
require dirname(__DIR__, 2) . '/includes/report_boot.php';
$pageTitle = 'Reports & Analytics';
require ROOT . '/includes/header.php'; ?>
<div class="row g-3">
  <?php foreach (ReportService::REPORTS as $key => [$title, $desc, $icon]): ?>
    <div class="col-md-6 col-xl-4"><a class="panel report-card" href="<?= url('modules/reports/view.php?r=' . $key) ?>"><i class="bi bi-<?= $icon ?>"></i>
      <div><strong class="d-block"><?= e($title) ?></strong><small><?= e($desc) ?></small></div></a></div>
  <?php endforeach; ?>
</div>
<?php require ROOT . '/includes/footer.php';

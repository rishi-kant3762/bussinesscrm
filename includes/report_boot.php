<?php
require dirname(__DIR__) . '/modules/reports/_init.php';
require ROOT . '/includes/ReportService.php';
$auth->require('reports.view');
if (!$auth->can('records.view_all')) { http_response_code(403); exit('403 - Reports need the "View all records" permission.'); }

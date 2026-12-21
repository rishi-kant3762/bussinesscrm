<?php
require __DIR__ . '/_init.php';
require ROOT . '/includes/Spreadsheet.php';
$auth->require('leads.view');

$rows = [array_merge(['Lead ID'], array_values(LeadService::FIELDS), ['Created Date'])];
foreach ($leads->search($_GET, 'id', 'desc', 10000) as $l) {
    $l['service_id'] = $l['service_name']; $l['source_id'] = $l['source_name'];
    $l['status_id'] = $l['status_name'];   $l['assigned_to'] = $l['assigned_name'];
    $rows[] = array_merge([$l['lead_code']], array_map(fn($f) => (string) $l[$f], array_keys(LeadService::FIELDS)), [$l['created_at']]);
}
log_activity($db, $auth->id(), 'lead_export', 'Exported ' . (count($rows) - 1) . ' leads');
$name = 'leads-' . date('Y-m-d');
if (($_GET['format'] ?? '') === 'xlsx' && class_exists('ZipArchive')) Spreadsheet::downloadXlsx($name, $rows);
Spreadsheet::downloadCsv($name, $rows);

<?php
require __DIR__ . '/_boot.php';
require ROOT . '/includes/BillingPdf.php';
$auth->require($c['perm'] . '.view');
$doc = $svc->find((int) ($_GET['id'] ?? 0));
if (!$doc) {
    http_response_code(404);
    exit('Not found.');
}
$pdf = BillingPdf::build($doc, $svc, company_info($db), $currency);
$svc->log((int) $doc['id'], $type . '_pdf', $doc[$c['number']] . ' PDF downloaded');
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $doc[$c['number']]) . '.pdf"');
header('Content-Length: ' . strlen($pdf));
echo $pdf;

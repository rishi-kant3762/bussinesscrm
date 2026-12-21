<?php
/** Permission-checked download; files are never reachable by a direct URL. */
require __DIR__ . '/_init.php';
$auth->require('customers.view');
$s = $db->prepare('SELECT * FROM documents WHERE id = ? AND deleted_at IS NULL');
$s->execute([(int) ($_GET['id'] ?? 0)]);
$doc = $s->fetch();
$path = $doc ? ROOT . '/storage/documents/' . basename($doc['stored_name']) : '';
if (!$doc || !$customers->find((int) $doc['customer_id']) || !is_file($path)) {
    http_response_code(404);
    exit('Document not found.');
}
header('Content-Type: application/octet-stream');
header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($doc['original_name']));
header('Content-Length: ' . filesize($path));
readfile($path);

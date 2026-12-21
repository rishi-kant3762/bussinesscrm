<?php
/** JSON endpoint: list (DataTables), bulk assign, delete. */
require __DIR__ . '/_init.php';
header('Content-Type: application/json');

$reply = function (array $data, int $code = 200): never {
    http_response_code($code);
    exit(json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE));
};
if (!$auth->check() || $auth->user()['must_change_password']) $reply(['message' => 'Please sign in again.'], 401);
if (!$auth->can('leads.view')) $reply(['message' => 'Not allowed.'], 403);
if (!is_post()) $reply(['message' => 'Invalid request.'], 405);
csrf_verify();

$action = post('action');
$ids = array_slice((array) ($_POST['ids'] ?? []), 0, 500);

if ($action === 'assign') {
    if (!$auth->can('leads.edit') || !$leads->seesAll()) $reply(['message' => 'You cannot assign leads.'], 403);
    $n = $leads->assign($ids, (int) post('user_id') ?: null);
    $reply(['message' => "$n lead(s) updated."]);
}
if ($action === 'delete') {
    if (!$auth->can('leads.delete')) $reply(['message' => 'You cannot delete leads.'], 403);
    $n = $leads->delete($ids);
    $reply(['message' => "$n lead(s) deleted."]);
}

$filters = (array) ($_POST['filters'] ?? []);
$keys = [1 => 'name', 3 => 'status', 4 => 'priority', 5 => 'budget', 6 => 'assigned', 7 => 'created'];
$sort = $keys[(int) ($_POST['order'][0]['column'] ?? 7)] ?? 'id';
$dir = ($_POST['order'][0]['dir'] ?? '') === 'asc' ? 'asc' : 'desc';
$length = min(100, max(10, (int) post('length')));
$currency = setting($db, 'currency_symbol', '₹');

$rows = array_map(fn($l) => [
    'id' => (int) $l['id'], 'code' => $l['lead_code'], 'name' => $l['full_name'], 'company' => $l['company_name'],
    'phone' => $l['phone'], 'email' => $l['email'], 'status' => $l['status_name'], 'color' => $l['status_color'],
    'priority' => $l['priority'], 'budget' => $l['budget'] === null ? '—' : $currency . number_format((float) $l['budget'], 2),
    'assigned' => $l['assigned_name'] ?? 'Unassigned', 'created' => date('d M Y', strtotime($l['created_at'])),
    'view' => url('modules/leads/view.php?id=' . $l['id']),
    'edit' => $auth->can('leads.edit') ? url('modules/leads/form.php?id=' . $l['id']) : null,
    'canDelete' => $auth->can('leads.delete'),
], $leads->search($filters, $sort, $dir, $length, (int) post('start')));

$reply(['draw' => (int) post('draw'), 'recordsTotal' => $leads->count([]), 'recordsFiltered' => $leads->count($filters), 'data' => $rows]);

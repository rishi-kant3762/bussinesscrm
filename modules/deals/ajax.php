<?php
require __DIR__ . '/_init.php';
header('Content-Type: application/json');
$reply = function (array $d, int $code = 200): never { http_response_code($code); exit(json_encode($d)); };
if (!$auth->check() || $auth->user()['must_change_password']) $reply(['message' => 'Please sign in again.'], 401);
if (!is_post()) $reply(['message' => 'Invalid request.'], 405);
csrf_verify();
$deal = $deals->find((int) post('id'));
if (post('action') === 'move') {
    if (!$auth->can('deals.edit')) $reply(['message' => 'You cannot change deals.'], 403);
    if (!$deal) $reply(['message' => 'Deal not found.'], 404);
    if (!isset(DealService::STAGES[post('stage')])) $reply(['message' => 'Invalid stage.'], 422);
    $deals->move($deal, post('stage'));
    $reply(['message' => 'Moved to ' . DealService::STAGES[post('stage')] . '.']);
}
$reply(['message' => 'Invalid request.'], 400);

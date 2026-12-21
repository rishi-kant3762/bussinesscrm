<?php
require __DIR__ . '/_init.php';
$auth->require();
$me = $auth->id();

if (is_post()) {
    csrf_verify();
    $a = post('action');
    if ($a === 'read_all') $db->prepare('UPDATE notifications SET read_at = NOW() WHERE user_id = ? AND read_at IS NULL')->execute([$me]);
    elseif ($a === 'read') $db->prepare('UPDATE notifications SET read_at = NOW() WHERE id = ? AND user_id = ? AND read_at IS NULL')->execute([(int) post('id'), $me]);
    elseif ($a === 'delete') $db->prepare('DELETE FROM notifications WHERE id = ? AND user_id = ?')->execute([(int) post('id'), $me]);
    elseif ($a === 'delete_read') $db->prepare('DELETE FROM notifications WHERE user_id = ? AND read_at IS NOT NULL')->execute([$me]);
    redirect('modules/notifications/index.php' . (query_string('tab') === 'unread' ? '?tab=unread' : ''));
}
$tab = query_string('tab') === 'unread' ? 'unread' : 'all';
$from = 'FROM notifications WHERE user_id = ?' . ($tab === 'unread' ? ' AND read_at IS NULL' : '');
$p = paginate($db, '*', $from, [$me], 'id DESC');

$ago = function (string $t): string {
    $d = time() - strtotime($t);
    return $d < 60 ? 'just now' : ($d < 3600 ? floor($d / 60) . ' min ago' : ($d < 86400 ? floor($d / 3600) . ' h ago' : date('d M Y, h:i A', strtotime($t))));
};
$pageTitle = 'Notifications';
require ROOT . '/includes/header.php'; ?>
<div class="d-flex flex-wrap gap-2 mb-3 align-items-center">
  <ul class="nav nav-pills gap-1 me-auto"><li class="nav-item-tab"><a class="nav-link <?= $tab === 'all' ? 'active' : '' ?>" href="?tab=all">All</a></li>
    <li class="nav-item-tab"><a class="nav-link <?= $tab === 'unread' ? 'active' : '' ?>" href="?tab=unread">Unread <span class="badge text-bg-light"><?= $unread ?></span></a></li></ul>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="read_all"><button class="btn btn-outline-secondary"><i class="bi bi-check2-all me-1"></i>Mark all read</button></form>
  <form method="post" class="js-confirm" data-title="Delete all read notifications?"><?= csrf_field() ?><input type="hidden" name="action" value="delete_read"><button class="btn btn-outline-secondary">Clear read</button></form>
</div>
<div class="panel">
  <?php if (!$p['rows']): ?><div class="empty"><i class="bi bi-bell"></i><?= $tab === 'unread' ? 'You are all caught up.' : 'No notifications yet.' ?></div><?php endif; ?>
  <?php foreach ($p['rows'] as $n): $isNew = $n['read_at'] === null; ?>
    <div class="list-row <?= $isNew ? 'notif-new' : '' ?>">
      <div class="d-flex gap-3 align-items-start text-break"><span class="notif-icon"><i class="bi bi-<?= NotificationService::ICONS[$n['type']] ?? 'bell' ?>"></i></span>
        <div><a class="fw-semibold text-decoration-none" href="<?= url('modules/notifications/go.php?id=' . $n['id']) ?>"><?= e($n['title']) ?></a>
          <small class="d-block"><?= e($n['message']) ?><?= $n['message'] ? ' · ' : '' ?><?= e($ago($n['created_at'])) ?></small></div></div>
      <div class="text-nowrap"><?php if ($isNew) action_button('read', (int) $n['id'], 'check2', 'Mark as read'); action_button('delete', (int) $n['id'], 'x-lg', 'Delete', '', 'btn-light text-danger'); ?></div>
    </div>
  <?php endforeach; ?>
  <?php if ($p['rows']) pager($p); ?>
</div>
<?php require ROOT . '/includes/footer.php';

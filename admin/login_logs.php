<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$auth->require('logs.view');

$q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$type = in_array($_GET['type'] ?? '', ['login', 'login_failed', 'logout'], true) ? $_GET['type'] : '';
$where = "a.action IN ('login','login_failed','logout')";
$args = [];
if ($type !== '') { $where .= ' AND a.action = ?'; $args[] = $type; }
if ($q !== '') {
    $where .= ' AND (u.full_name LIKE ? OR a.description LIKE ? OR a.ip_address LIKE ?)';
    $like = '%' . addcslashes($q, '%_\\') . '%';
    array_push($args, $like, $like, $like);
}
$from = "FROM activity_logs a LEFT JOIN users u ON u.id = a.user_id WHERE $where";
$c = $db->prepare("SELECT COUNT(*) $from");
$c->execute($args);
$total = (int) $c->fetchColumn();
$perPage = 20;
$pages = max(1, (int) ceil($total / $perPage));
$page = min($pages, max(1, (int) ($_GET['page'] ?? 1)));
$s = $db->prepare("SELECT a.*, u.full_name $from ORDER BY a.id DESC LIMIT $perPage OFFSET " . (($page - 1) * $perPage));
$s->execute($args);
$rows = $s->fetchAll();

$pageTitle = 'Login Activity';
require ROOT . '/includes/header.php'; ?>
<div class="panel">
  <form class="row g-2 mb-3">
    <div class="col-sm-5"><input class="form-control" name="q" value="<?= e($q) ?>" placeholder="Search name, email or IP"></div>
    <div class="col-sm-3"><select class="form-select" name="type">
      <option value="">All events</option>
      <?php foreach (['login' => 'Login', 'login_failed' => 'Failed login', 'logout' => 'Logout'] as $v => $l): ?>
        <option value="<?= $v ?>" <?= $type === $v ? 'selected' : '' ?>><?= $l ?></option>
      <?php endforeach; ?>
    </select></div>
    <div class="col-auto"><button class="btn btn-primary">Filter</button> <a class="btn btn-light" href="<?= url('admin/login_logs.php') ?>">Reset</a></div>
  </form>
  <?php if (!$rows): ?>
    <div class="empty"><i class="bi bi-search"></i>No activity matches your search.</div>
  <?php else: ?>
    <div class="table-responsive"><table class="table table-hover align-middle">
      <thead><tr><th>Date & time</th><th>User</th><th>Event</th><th>IP address</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr><td class="text-nowrap"><?= e(date('d M Y, h:i A', strtotime($r['created_at']))) ?></td>
            <td><?= e($r['full_name'] ?? 'Unknown') ?></td>
            <td><span class="badge <?= $r['action'] === 'login_failed' ? 'text-bg-danger' : 'text-bg-light' ?>"><?= e($r['description']) ?></span></td>
            <td><?= e($r['ip_address']) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
      <small class="text-secondary"><?= $total ?> records · page <?= $page ?> of <?= $pages ?></small>
      <div class="btn-group">
        <a class="btn btn-outline-secondary btn-sm <?= $page <= 1 ? 'disabled' : '' ?>" href="?<?= e(http_build_query(['q' => $q, 'type' => $type, 'page' => $page - 1])) ?>">Previous</a>
        <a class="btn btn-outline-secondary btn-sm <?= $page >= $pages ? 'disabled' : '' ?>" href="?<?= e(http_build_query(['q' => $q, 'type' => $type, 'page' => $page + 1])) ?>">Next</a>
      </div>
    </div>
  <?php endif; ?>
</div>
<?php require ROOT . '/includes/footer.php';

<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$auth->require('roles.view');

$roles = $db->query('SELECT id, name, slug FROM roles ORDER BY id')->fetchAll();

if (is_post()) {        // AJAX save of one role
    header('Content-Type: application/json');
    csrf_verify();
    $roleId = (int) post('role_id');
    $role = current(array_filter($roles, fn($r) => (int) $r['id'] === $roleId));
    if (!$auth->can('roles.edit') || !$role || $role['slug'] === 'admin') {
        http_response_code(403);
        exit(json_encode(['ok' => false, 'message' => 'This role cannot be changed.']));
    }
    $ids = array_unique(array_map('intval', (array) ($_POST['permissions'] ?? [])));
    $db->beginTransaction();
    $db->prepare('DELETE FROM role_permissions WHERE role_id = ?')->execute([$roleId]);
    $ins = $db->prepare('INSERT INTO role_permissions (role_id, permission_id) SELECT ?, id FROM permissions WHERE id = ?');
    foreach ($ids as $id) $ins->execute([$roleId, $id]);
    log_activity($db, $auth->id(), 'permissions_update', 'Updated permissions for ' . $role['name']);
    $db->commit();
    exit(json_encode(['ok' => true, 'message' => 'Permissions saved for ' . $role['name'] . '.']));
}

$matrix = [];
foreach ($db->query('SELECT id, module, action FROM permissions ORDER BY id') as $p) $matrix[$p['module']][$p['action']] = $p['id'];
$granted = [];
foreach ($db->query('SELECT role_id, permission_id FROM role_permissions') as $g) $granted[$g['role_id']][$g['permission_id']] = true;

$pageTitle = 'Roles & Permissions';
require ROOT . '/includes/header.php'; ?>
<ul class="nav nav-pills gap-1 mb-3">
  <?php foreach ($roles as $i => $r): ?>
    <li class="nav-item"><button class="nav-link <?= $i === 1 ? 'active' : '' ?>" data-bs-toggle="pill" data-bs-target="#role<?= $r['id'] ?>"><?= e($r['name']) ?></button></li>
  <?php endforeach; ?>
</ul>
<div class="tab-content">
<?php foreach ($roles as $i => $r): $locked = $r['slug'] === 'admin' || !$auth->can('roles.edit'); ?>
  <div class="tab-pane <?= $i === 1 ? 'show active' : '' ?>" id="role<?= $r['id'] ?>">
    <form class="panel js-permissions">
      <input type="hidden" name="role_id" value="<?= $r['id'] ?>">
      <?php if ($r['slug'] === 'admin'): ?><p class="text-secondary">Admin always has full access.</p><?php endif; ?>
      <div class="table-responsive"><table class="table align-middle">
        <thead><tr><th>Module</th><th>Allowed actions</th></tr></thead>
        <tbody>
        <?php foreach ($matrix as $module => $actions): ?>
          <tr><td class="text-capitalize fw-medium"><?= e($module) ?></td><td>
            <?php foreach ($actions as $action => $pid): ?>
              <label class="form-check form-check-inline">
                <input class="form-check-input" type="checkbox" name="permissions[]" value="<?= $pid ?>" <?= isset($granted[$r['id']][$pid]) ? 'checked' : '' ?> <?= $locked ? 'disabled' : '' ?>>
                <span class="form-check-label"><?= e(ucfirst(str_replace('_', ' ', $action))) ?></span>
              </label>
            <?php endforeach; ?>
          </td></tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <?php if (!$locked): ?><button class="btn btn-primary">Save permissions</button><?php endif; ?>
    </form>
  </div>
<?php endforeach; ?>
</div>
<?php require ROOT . '/includes/footer.php';

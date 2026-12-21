<?php
require __DIR__ . '/_init.php';
$auth->require('settings.edit');

if (is_post()) {
    csrf_verify();
    $id = (int) post('id');
    $s = $db->prepare('SELECT * FROM lead_statuses WHERE id = ?');
    $s->execute([$id]);
    $status = $s->fetch() ?: null;

    if (post('action') === 'delete') {
        $u = $db->prepare('SELECT COUNT(*) FROM leads WHERE status_id = ?');
        $u->execute([$id]);
        if (!$status || $status['is_system']) flash('error', 'This status cannot be deleted.');
        elseif ($u->fetchColumn() > 0) flash('error', 'This status is used by leads (including deleted ones), so it cannot be removed.');
        else { $db->prepare('DELETE FROM lead_statuses WHERE id = ?')->execute([$id]); flash('success', 'Status deleted.'); }
    } else {
        // System statuses drive dashboard counts and automation, so their names stay fixed
        $name = $status && $status['is_system'] ? $status['name'] : post('name');
        $color = post('color');
        $order = max(0, min(999, (int) post('sort_order')));
        if ($name === '' || mb_strlen($name) > 60 || !preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
            flash('error', 'Enter a name (max 60 characters) and a colour.');
        } else {
            try {
                if ($status) $db->prepare('UPDATE lead_statuses SET name = ?, color = ?, sort_order = ? WHERE id = ?')->execute([$name, $color, $order, $id]);
                else $db->prepare('INSERT INTO lead_statuses (name, color, sort_order) VALUES (?,?,?)')->execute([$name, $color, $order]);
                log_activity($db, $auth->id(), 'status_save', 'Saved lead status ' . $name);
                flash('success', 'Status saved.');
            } catch (PDOException $ex) {
                if ($ex->getCode() !== '23000') throw $ex;
                flash('error', 'A status with this name already exists.');
            }
        }
    }
    redirect('modules/leads/statuses.php');
}
$statuses = $db->query('SELECT * FROM lead_statuses ORDER BY sort_order, id')->fetchAll();
$pageTitle = 'Lead Statuses';
$scripts = ['assets/js/leads.js'];
require ROOT . '/includes/header.php'; ?>
<div class="panel" style="max-width:820px">
  <?php foreach (array_merge($statuses, [['id' => 0, 'name' => '', 'color' => '#2563eb', 'sort_order' => count($statuses) + 1, 'is_system' => 0]]) as $s): ?>
    <?php if (!$s['id']): ?><h2 class="mt-4">Add new status</h2><?php endif; ?>
    <div class="d-flex flex-wrap gap-2 mb-2">
      <form method="post" class="d-flex gap-2 flex-grow-1">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= $s['id'] ?>">
        <input class="form-control form-control-color flex-shrink-0" type="color" name="color" value="<?= e($s['color']) ?>" aria-label="Colour">
        <input class="form-control" name="name" value="<?= e($s['name']) ?>" maxlength="60" required placeholder="Status name" aria-label="Name" <?= $s['is_system'] ? 'readonly' : '' ?>>
        <input class="form-control flex-shrink-0" style="width:80px" type="number" name="sort_order" value="<?= (int) $s['sort_order'] ?>" aria-label="Order">
        <button class="btn btn-primary"><?= $s['id'] ? 'Save' : 'Add' ?></button>
      </form>
      <?php if ($s['id']): ?>
      <form method="post" class="js-confirm" data-title="Delete this status?">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= $s['id'] ?>"><input type="hidden" name="action" value="delete">
        <button class="btn btn-outline-danger" <?= $s['is_system'] ? 'disabled title="System status"' : 'title="Delete"' ?>><i class="bi bi-trash"></i></button>
      </form>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
  <a class="btn btn-light mt-3" href="<?= url('modules/leads/index.php') ?>">Back to leads</a>
</div>
<?php require ROOT . '/includes/footer.php';

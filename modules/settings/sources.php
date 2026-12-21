<?php
require __DIR__ . '/_init.php';
$auth->require('settings.view');
if (is_post()) {
    $auth->require('settings.edit');
    csrf_verify();
    $id = (int) post('id');
    if (post('action') === 'delete') {
        $u = $db->prepare('SELECT COUNT(*) FROM leads WHERE source_id = ?'); $u->execute([$id]);
        if ($u->fetchColumn() > 0) flash('error', 'This source is used by leads. Mark it inactive instead.');
        else { $db->prepare('DELETE FROM lead_sources WHERE id = ?')->execute([$id]); flash('success', 'Source deleted.'); }
    } else {
        $name = post('name');
        if ($name === '' || mb_strlen($name) > 80) flash('error', 'Enter a name (max 80 characters).');
        else {
            try {
                if ($id) $db->prepare('UPDATE lead_sources SET name = ?, is_active = ? WHERE id = ?')->execute([$name, post('is_active') === '1' ? 1 : 0, $id]);
                else $db->prepare('INSERT INTO lead_sources (name) VALUES (?)')->execute([$name]);
                log_activity($db, $auth->id(), 'source_save', 'Saved lead source ' . $name);
                flash('success', 'Source saved.');
            } catch (PDOException $ex) { if ($ex->getCode() !== '23000') throw $ex; flash('error', 'A source with this name already exists.'); }
        }
    }
    redirect('modules/settings/sources.php');
}
$rows = $db->query('SELECT s.*, (SELECT COUNT(*) FROM leads l WHERE l.source_id = s.id) used FROM lead_sources s ORDER BY s.name')->fetchAll();
$edit = $auth->can('settings.edit');
$pageTitle = 'Lead Sources';
require ROOT . '/includes/header.php'; ?>
<div class="panel" style="max-width:760px">
  <?php foreach (array_merge($rows, $edit ? [['id' => 0, 'name' => '', 'is_active' => 1, 'used' => 0]] : []) as $r): ?>
    <?php if (!$r['id']): ?><h2 class="mt-4">Add new source</h2><?php endif; ?>
    <div class="d-flex flex-wrap gap-2 mb-2">
      <form method="post" class="d-flex gap-2 flex-grow-1 align-items-center"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $r['id'] ?>">
        <input class="form-control" name="name" value="<?= e($r['name']) ?>" maxlength="80" required placeholder="Source name" aria-label="Name" <?= $edit ? '' : 'disabled' ?>>
        <?php if ($r['id']): ?><label class="text-nowrap"><input type="checkbox" name="is_active" value="1" <?= $r['is_active'] ? 'checked' : '' ?> <?= $edit ? '' : 'disabled' ?>> Active</label><small class="text-secondary text-nowrap"><?= (int) $r['used'] ?> leads</small><?php endif; ?>
        <?php if ($edit): ?><button class="btn btn-primary"><?= $r['id'] ? 'Save' : 'Add' ?></button><?php endif; ?></form>
      <?php if ($r['id'] && $edit): ?><form method="post" class="js-confirm" data-title="Delete this source?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $r['id'] ?>"><input type="hidden" name="action" value="delete"><button class="btn btn-outline-danger" title="Delete" aria-label="Delete"><i class="bi bi-trash"></i></button></form><?php endif; ?>
    </div>
  <?php endforeach; ?>
  <a class="btn btn-light mt-3" href="<?= url('modules/settings/index.php') ?>">Back to settings</a>
</div>
<?php require ROOT . '/includes/footer.php';

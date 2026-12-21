<?php
require __DIR__ . '/_init.php';
$auth->require('settings.view');
if (is_post()) {
    $auth->require('settings.edit');
    csrf_verify();
    $id = (int) post('id');
    if (post('action') === 'delete') {
        // Soft delete; the name is freed so it can be created again
        $db->prepare("UPDATE services SET deleted_at = NOW(), is_active = 0, name = CONCAT(LEFT(name, 100), ' ~del', id) WHERE id = ? AND deleted_at IS NULL")->execute([$id]);
        flash('success', 'Service deleted.');
    } else {
        $name = post('name'); $price = post('price'); $tax = post('tax_percent');
        if ($name === '' || mb_strlen($name) > 120) flash('error', 'Enter a name (max 120 characters).');
        elseif (!is_numeric($price) || $price < 0 || $price > 1000000000) flash('error', 'Price must be 0 or more.');
        elseif (!is_numeric($tax) || $tax < 0 || $tax > 100) flash('error', 'Tax must be between 0 and 100.');
        else {
            try {
                if ($id) $db->prepare('UPDATE services SET name = ?, price = ?, tax_percent = ?, is_active = ? WHERE id = ? AND deleted_at IS NULL')->execute([$name, $price, $tax, post('is_active') === '1' ? 1 : 0, $id]);
                else $db->prepare('INSERT INTO services (name, price, tax_percent) VALUES (?,?,?)')->execute([$name, $price, $tax]);
                log_activity($db, $auth->id(), 'service_save', 'Saved service ' . $name);
                flash('success', 'Service saved.');
            } catch (PDOException $ex) { if ($ex->getCode() !== '23000') throw $ex; flash('error', 'A service with this name already exists.'); }
        }
    }
    redirect('modules/settings/services.php');
}
$rows = $db->query('SELECT * FROM services WHERE deleted_at IS NULL ORDER BY name')->fetchAll();
$edit = $auth->can('settings.edit');
$pageTitle = 'Services';
require ROOT . '/includes/header.php'; ?>
<div class="panel" style="max-width:900px">
  <p class="text-secondary small">Price and tax fill in automatically when the service is chosen on a quotation or invoice.</p>
  <?php foreach (array_merge($rows, $edit ? [['id' => 0, 'name' => '', 'price' => '0', 'tax_percent' => setting($db, 'default_tax_percent', '18'), 'is_active' => 1]] : []) as $r): ?>
    <?php if (!$r['id']): ?><h2 class="mt-4">Add new service</h2><?php endif; ?>
    <div class="d-flex flex-wrap gap-2 mb-2">
      <form method="post" class="d-flex flex-wrap gap-2 flex-grow-1 align-items-center"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $r['id'] ?>">
        <input class="form-control" style="flex:1 1 200px;width:auto" name="name" value="<?= e($r['name']) ?>" maxlength="120" required placeholder="Service name" aria-label="Name" <?= $edit ? '' : 'disabled' ?>>
        <input class="form-control" style="width:120px" type="number" step="0.01" min="0" name="price" value="<?= e($r['price']) ?>" aria-label="Price" <?= $edit ? '' : 'disabled' ?>>
        <input class="form-control" style="width:90px" type="number" step="0.01" min="0" max="100" name="tax_percent" value="<?= e($r['tax_percent']) ?>" aria-label="Tax %" <?= $edit ? '' : 'disabled' ?>>
        <?php if ($r['id']): ?><label class="text-nowrap"><input type="checkbox" name="is_active" value="1" <?= $r['is_active'] ? 'checked' : '' ?> <?= $edit ? '' : 'disabled' ?>> Active</label><?php endif; ?>
        <?php if ($edit): ?><button class="btn btn-primary"><?= $r['id'] ? 'Save' : 'Add' ?></button><?php endif; ?></form>
      <?php if ($r['id'] && $edit): ?><form method="post" class="js-confirm" data-title="Delete this service?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $r['id'] ?>"><input type="hidden" name="action" value="delete"><button class="btn btn-outline-danger" title="Delete" aria-label="Delete"><i class="bi bi-trash"></i></button></form><?php endif; ?>
    </div>
  <?php endforeach; ?>
  <a class="btn btn-light mt-3" href="<?= url('modules/settings/index.php') ?>">Back to settings</a>
</div>
<?php require ROOT . '/includes/footer.php';

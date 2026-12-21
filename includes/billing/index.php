<?php
require __DIR__ . '/_boot.php';
$auth->require($c['perm'] . '.view');

if (is_post() && post('action') === 'delete') {
  $auth->require($c['perm'] . '.delete');
  csrf_verify();
  $doc = $svc->find((int) post('id'));
  $err = $doc ? $svc->delete($doc) : $c['label'] . ' not found.';
  flash($err ? 'error' : 'success', $err ?? $c['label'] . ' deleted.');
  redirect("modules/{$c['dir']}/index.php");
}
$f = ['q' => query_string('q'), 'status' => query_string('status'), 'from' => query_string('from'), 'to' => query_string('to')];
[$from, $args] = $svc->from($f);
$p = paginate($db, $svc->columns(), $from, $args, 'd.id DESC');
$statuses = $c['statuses'] + ($type === 'invoice' ? ['overdue' => 'Overdue'] : []);

$pageTitle = $c['label'] . 's';
require ROOT . '/includes/header.php'; ?>
<?php if ($auth->can($c['perm'] . '.create')): ?><a class="btn btn-primary mb-3" href="<?= url("modules/{$c['dir']}/form.php") ?>"><i class="bi bi-plus-lg me-1"></i>Create <?= $c['label'] ?></a><?php endif; ?>
<div class="panel">
  <form class="row g-2 mb-3">
    <div class="col-md-3"><input class="form-control" name="q" value="<?= e($f['q']) ?>" placeholder="Search number or customer"></div>
    <div class="col-6 col-md-2"><select class="form-select" name="status" aria-label="Status">
        <option value="">All statuses</option>
        <?php foreach ($statuses as $v => $l): ?><option value="<?= $v ?>" <?= $f['status'] === $v ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
      </select></div>
    <div class="col-6 col-md-2"><input class="form-control" type="date" name="from" value="<?= e($f['from']) ?>" aria-label="From date"></div>
    <div class="col-6 col-md-2"><input class="form-control" type="date" name="to" value="<?= e($f['to']) ?>" aria-label="To date"></div>
    <div class="col-auto"><button class="btn btn-primary">Filter</button> <a class="btn btn-light" href="<?= url("modules/{$c['dir']}/index.php") ?>">Reset</a></div>
  </form>
  <?php if (!$p['rows']): ?><div class="empty"><i class="bi bi-file-earmark-text"></i>No <?= strtolower($c['label']) ?>s found.</div><?php else: ?>
    <div class="table-responsive">
      <table class="table table-hover align-middle">
        <thead>
          <tr>
            <th><?= $c['label'] ?></th>
            <th>Customer</th>
            <th>Date</th>
            <th><?= $c['dueLabel'] ?></th>
            <th class="text-end">Total</th>
            <?php if ($type === 'invoice'): ?><th class="text-end">Balance</th><?php endif; ?><th>Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($p['rows'] as $d): $link = url("modules/{$c['dir']}/view.php?id={$d['id']}"); ?>
            <tr>
              <td><a class="fw-semibold text-decoration-none" href="<?= $link ?>"><?= e($d[$c['number']]) ?></a></td>
              <td><?= e($d['customer_name']) ?><small class="d-block text-secondary"><?= e($d['customer_company']) ?></small></td>
              <td class="text-nowrap"><?= e(date('d M Y', strtotime($d[$c['date']]))) ?></td>
              <td class="text-nowrap"><?= $d[$c['due']] ? e(date('d M Y', strtotime($d[$c['due']]))) : '—' ?></td>
              <td class="text-end"><?= e($money($d['total'])) ?></td>
              <?php if ($type === 'invoice'): ?><td class="text-end"><?= e($money($d['payment_status'] === 'cancelled' ? 0 : $d['total'] - $d['paid'])) ?></td><?php endif; ?>
              <td><?= billing_badge($svc, $d) ?></td>
              <td class="text-nowrap"><a class="btn btn-sm btn-light" href="<?= $link ?>" title="View"><i class="bi bi-eye"></i></a>
                <?php if ($auth->can($c['perm'] . '.edit')): ?><a class="btn btn-sm btn-light" href="<?= url("modules/{$c['dir']}/form.php?id={$d['id']}") ?>" title="Edit"><i class="bi bi-pencil"></i></a><?php endif; ?>
                <a class="btn btn-sm btn-light" href="<?= url("modules/{$c['dir']}/pdf.php?id={$d['id']}") ?>" title="Download PDF"><i class="bi bi-file-earmark-pdf"></i></a>
                <a class="btn btn-sm btn-light" href="<?= url("modules/{$c['dir']}/print.php?id={$d['id']}") ?>" target="_blank" rel="noopener" title="Print"><i class="bi bi-printer"></i></a>
                <?php if ($auth->can($c['perm'] . '.delete')) action_button('delete', (int) $d['id'], 'trash', 'Delete', 'Delete this ' . strtolower($c['label']) . '?', 'btn-light text-danger'); ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php pager($p);
                                                                                                                                    endif; ?>
</div>
<?php require ROOT . '/includes/footer.php';

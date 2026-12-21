<?php
/** Helpers shared by the customer, follow-up and task modules. */

/** Visibility rule. The id is an int from the session, so it is safe to inline. */
function own_sql(Auth $auth, string $column): string
{
    return $auth->can('records.view_all') ? '' : " AND $column = " . $auth->id();
}

function active_users(PDO $db): array
{
    return $db->query("SELECT id, full_name FROM users WHERE status = 'active' AND deleted_at IS NULL ORDER BY full_name")->fetchAll(PDO::FETCH_KEY_PAIR);
}

function query_string(string $key): string
{
    return is_string($_GET[$key] ?? null) ? trim($_GET[$key]) : '';
}

function like(string $q): string
{
    return '%' . addcslashes($q, '%_\\') . '%';
}

/** Runs "SELECT $select $from ORDER BY $order" one page at a time. */
function paginate(PDO $db, string $select, string $from, array $args, string $order, int $perPage = 20): array
{
    $c = $db->prepare("SELECT COUNT(*) $from");
    $c->execute($args);
    $total = (int) $c->fetchColumn();
    $pages = max(1, (int) ceil($total / $perPage));
    $page = min($pages, max(1, (int) ($_GET['page'] ?? 1)));
    $s = $db->prepare("SELECT $select $from ORDER BY $order LIMIT $perPage OFFSET " . (($page - 1) * $perPage));
    $s->execute($args);
    return ['rows' => $s->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => $pages];
}

function pager(array $p): void
{
    $link = fn(int $n) => '?' . e(http_build_query(array_merge($_GET, ['page' => $n]))); ?>
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
      <small class="text-secondary"><?= $p['total'] ?> records · page <?= $p['page'] ?> of <?= $p['pages'] ?></small>
      <div class="btn-group">
        <a class="btn btn-outline-secondary btn-sm <?= $p['page'] <= 1 ? 'disabled' : '' ?>" href="<?= $link($p['page'] - 1) ?>">Previous</a>
        <a class="btn btn-outline-secondary btn-sm <?= $p['page'] >= $p['pages'] ? 'disabled' : '' ?>" href="<?= $link($p['page'] + 1) ?>">Next</a>
      </div>
    </div>
<?php }

/** Small POST button (with confirmation) used for delete / complete actions. */
function action_button(string $action, int $id, string $icon, string $label, string $confirm = '', string $class = 'btn-light'): void
{ ?>
    <form method="post" class="d-inline <?= $confirm ? 'js-confirm' : '' ?>" data-title="<?= e($confirm) ?>">
      <?= csrf_field() ?><input type="hidden" name="action" value="<?= e($action) ?>"><input type="hidden" name="id" value="<?= $id ?>">
      <button class="btn btn-sm <?= $class ?>" title="<?= e($label) ?>" aria-label="<?= e($label) ?>"><i class="bi bi-<?= $icon ?>"></i></button>
    </form>
<?php }

/** Follow-ups of one lead or customer, shown on their detail pages. */
function followup_panel(PDO $db, Auth $auth, string $column, int $id): void
{
    $column = $column === 'lead_id' ? 'f.lead_id' : 'f.customer_id';
    $s = $db->prepare("SELECT f.*, u.full_name FROM followups f LEFT JOIN users u ON u.id = f.assigned_to
                       WHERE f.deleted_at IS NULL AND $column = ?" . own_sql($auth, 'f.assigned_to') . ' ORDER BY f.followup_at DESC LIMIT 50');
    $s->execute([$id]); ?>
    <section class="panel mt-3"><h2>Follow-ups</h2>
    <?php $rows = $s->fetchAll(); if (!$rows): ?><div class="empty"><i class="bi bi-telephone"></i>No follow-ups yet.</div><?php endif; ?>
    <?php foreach ($rows as $f): ?>
      <div class="list-row"><div class="text-break"><strong><?= e(date('d M Y, h:i A', strtotime($f['followup_at']))) ?></strong>
        <small><?= e($f['full_name'] ?? 'Unassigned') ?><?= $f['call_notes'] ? ' · Call: ' . e($f['call_notes']) : '' ?><?= $f['meeting_notes'] ? ' · Meeting: ' . e($f['meeting_notes']) : '' ?></small></div>
        <?= followup_badge($f) ?></div>
    <?php endforeach; ?>
    </section>
<?php }

function followup_badge(array $f): string
{
    if ($f['status'] === 'completed') return '<span class="badge text-bg-success">Completed</span>';
    if ($f['status'] === 'cancelled') return '<span class="badge text-bg-secondary">Cancelled</span>';
    return strtotime($f['followup_at']) < time() ? '<span class="badge text-bg-danger">Overdue</span>' : '<span class="badge text-bg-primary">Pending</span>';
}

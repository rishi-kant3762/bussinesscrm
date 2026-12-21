<?php
/** [label, icon, path (null = arrives in a later phase), permission, phase] */
$menu = [
    ['Dashboard',           'speedometer2',  'dashboard.php',   'dashboard.view',   null],
    ['Leads',               'person-plus',   'modules/leads/index.php', 'leads.view', null],
    ['Customers',           'people', 'modules/customers/index.php', 'customers.view', null],
    ['Follow-ups',          'telephone', 'modules/followups/index.php', 'followups.view', null],
    ['Tasks',               'check2-square', 'modules/tasks/index.php', 'tasks.view', null],
    ['Deals & Sales',       'kanban', 'modules/deals/index.php', 'deals.view', null],
    ['Quotations',          'file-earmark-text', 'modules/quotations/index.php', 'quotations.view', null],
    ['Invoices',            'receipt', 'modules/invoices/index.php', 'invoices.view', null],
    ['Payments',            'credit-card', 'modules/payments/index.php', 'payments.view', null],
    ['Employees',           'person-badge', 'modules/employees/index.php', 'employees.view', null],
    ['Reports',             'bar-chart', 'modules/reports/index.php', 'reports.view', null],
    ['Notifications',       'bell', 'modules/notifications/index.php', null, null],
    ['Roles & Permissions', 'shield-lock',   'admin/roles.php', 'roles.view',       null],
    ['Login Activity',      'clock-history', 'admin/login_logs.php', 'logs.view',   null],
    ['Settings',            'gear', 'modules/settings/index.php', 'settings.view', null],
];
$current = substr($_SERVER['SCRIPT_NAME'], strlen(BASE) + 1);
?>
<aside class="sidebar" id="sidebar">
  <a class="brand" href="<?= url('dashboard.php') ?>"><?php $logo = setting($db, 'company_logo'); if (preg_match('/^logo-[a-f0-9]+\.(png|jpe?g)$/', $logo)): ?><img class="brand-logo" src="<?= url('assets/uploads/' . $logo) ?>" alt=""><?php else: ?><span class="brand-mark"><i class="bi bi-hexagon-fill"></i></span><?php endif; ?><span class="label"><?= e($company) ?></span></a>
  <nav>
    <?php foreach ($menu as [$label, $icon, $path, $perm, $phase]):
        if ($perm !== null && !$auth->can($perm)) continue; ?>
      <?php if ($path): ?>
        <a class="nav-item <?= $current === $path || (str_starts_with($path, 'modules/') && str_starts_with($current, dirname($path) . '/')) ? 'active' : '' ?>" href="<?= url($path) ?>" title="<?= e($label) ?>"><i class="bi bi-<?= $icon ?>"></i><span class="label"><?= e($label) ?></span><?php if ($label === 'Notifications' && $unread > 0): ?><span class="badge text-bg-danger ms-auto label"><?= $unread ?></span><?php endif; ?></a>
      <?php else: ?>
        <span class="nav-item disabled" aria-disabled="true" title="<?= e($label) ?> is added in phase <?= $phase ?>"><i class="bi bi-<?= $icon ?>"></i><span class="label"><?= e($label) ?></span><small class="label">Phase <?= $phase ?></small></span>
      <?php endif; ?>
    <?php endforeach; ?>
    <form method="post" action="<?= url('logout.php') ?>" class="js-logout">
      <?= csrf_field() ?>
      <button class="nav-item" title="Logout"><i class="bi bi-box-arrow-right"></i><span class="label">Logout</span></button>
    </form>
  </nav>
</aside>
<div class="backdrop" id="backdrop"></div>

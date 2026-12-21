<?php $me = $auth->user(); ?>
<header class="topbar">
  <button class="btn btn-light" id="toggleSidebar" aria-label="Toggle menu"><i class="bi bi-list fs-5"></i></button>
  <h1 class="page-title"><?= e($pageTitle) ?></h1>
  <a class="btn btn-light position-relative ms-auto" href="<?= url('modules/notifications/index.php') ?>" aria-label="Notifications"><i class="bi bi-bell fs-5"></i>
    <?php if ($unread > 0): ?><span class="position-absolute top-0 start-100 translate-middle badge rounded-pill text-bg-danger"><?= $unread > 99 ? '99+' : $unread ?></span><?php endif; ?></a>
  <div class="dropdown">
    <button class="btn user-btn dropdown-toggle" data-bs-toggle="dropdown">
      <span class="avatar"><?= e(mb_strtoupper(mb_substr($me['full_name'], 0, 1))) ?></span>
      <span class="d-none d-sm-inline text-start"><strong><?= e($me['full_name']) ?></strong><small><?= e($me['role_name']) ?></small></span>
    </button>
    <ul class="dropdown-menu dropdown-menu-end">
      <li><a class="dropdown-item" href="<?= url('auth/profile.php') ?>"><i class="bi bi-person me-2"></i>My profile</a></li>
      <li><a class="dropdown-item" href="<?= url('auth/change_password.php') ?>"><i class="bi bi-key me-2"></i>Change password</a></li>
    </ul>
  </div>
</header>

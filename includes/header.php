<?php
/** Page head + layout opening. Expects: $pageTitle, $db, $auth. */
$company = setting($db, 'company_name', 'Business CRM');
$notifications = new NotificationService($db, $auth);
$notifications->tick();                       // creates follow-up / task reminders (at most every 5 minutes)
$unread = $notifications->unread();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="<?= csrf_token() ?>">
  <title><?= e($pageTitle) ?> · <?= e($company) ?></title>
  <link rel="stylesheet" href="<?= url('assets/vendor/bootstrap/bootstrap.min.css') ?>">
  <link rel="stylesheet" href="<?= url('assets/vendor/icons/bootstrap-icons.min.css') ?>">
  <?php foreach ($styles ?? [] as $css): ?><link rel="stylesheet" href="<?= url($css) ?>"><?php endforeach; ?>
  <link rel="stylesheet" href="<?= url('assets/css/app.css') ?>">
</head>
<body>
<?php require ROOT . '/includes/sidebar.php'; ?>
<div class="main">
<?php require ROOT . '/includes/navbar.php'; ?>
<main class="content">
<?php if (!empty($_SESSION['flash'])): $flashNow = $_SESSION['flash']; unset($_SESSION['flash']); ?>
  <div id="flash" data-type="<?= e($flashNow['type']) ?>" data-message="<?= e($flashNow['message']) ?>"></div>
<?php endif; ?>

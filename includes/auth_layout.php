<?php

/** Shared layout for login / password pages. */
function auth_page_start(string $title, ?string $error = null, ?string $success = null): void
{ ?>
  <!doctype html>
  <html lang="en">

  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> · CRM</title>
    <link rel="stylesheet" href="<?= url('assets/vendor/bootstrap/bootstrap.min.css') ?>">
    <link rel="stylesheet" href="<?= url('assets/vendor/icons/bootstrap-icons.min.css') ?>">
    <link rel="stylesheet" href="<?= url('assets/css/app.css') ?>">
  </head>

  <body class="auth-body">
    <div class="auth-card">
      <span class="brand-mark mb-3"><i class="bi bi-hexagon-fill"></i></span>
      <h1><?= e($title) ?></h1>
      <?php if ($error): ?><div class="alert alert-danger py-2" role="alert"><?= e($error) ?></div><?php endif; ?>
      <?php if ($success): ?><div class="alert alert-success py-2" role="status"><?= e($success) ?></div><?php endif; ?>
    <?php }

  function auth_page_end(): void
  {
    echo '</div></body></html>';
  }

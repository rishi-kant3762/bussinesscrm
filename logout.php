<?php
require __DIR__ . '/includes/bootstrap.php';
if (is_post()) {            // POST + CSRF only, so other sites cannot log users out
    csrf_verify();
    $auth->logout();
    redirect('login.php');
}
redirect('dashboard.php');

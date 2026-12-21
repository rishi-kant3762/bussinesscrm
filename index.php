<?php
require __DIR__ . '/includes/bootstrap.php';
redirect($auth->check() ? 'dashboard.php' : 'login.php');

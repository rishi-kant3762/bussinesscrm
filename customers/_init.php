<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require ROOT . '/includes/records.php';
require ROOT . '/includes/CustomerService.php';
$customers = new CustomerService($db, $auth);

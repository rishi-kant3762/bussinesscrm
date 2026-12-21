<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require ROOT . '/includes/records.php';
require ROOT . '/includes/CustomerService.php';
require ROOT . '/includes/LeadService.php';
require ROOT . '/includes/DealService.php';
$deals = new DealService($db, $auth);

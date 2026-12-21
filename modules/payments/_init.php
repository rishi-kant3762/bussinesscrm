<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require ROOT . '/includes/records.php';
require ROOT . '/includes/BillingService.php';
require ROOT . '/includes/PaymentService.php';
$payments = new PaymentService($db, $auth);
$currency = setting($db, 'currency_symbol', '₹');
$money = fn($v) => $currency . number_format((float) $v, 2);

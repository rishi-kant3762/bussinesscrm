<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require ROOT . '/includes/records.php';
require ROOT . '/includes/EmployeeService.php';
$employees = new EmployeeService($db, $auth);

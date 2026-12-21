<?php

/** Loaded first by every page: config, errors, headers, session, DB. */

declare(strict_types=1);

define('ROOT', dirname(__DIR__));
$config = require ROOT . '/config/config.php';
date_default_timezone_set($config['timezone']);

ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', ROOT . '/storage/error.log');
set_exception_handler(function (Throwable $e): void {
    error_log((string) $e);
    http_response_code(500);
    echo '<h3>Something went wrong.</h3><p>Please check the database settings in config/config.php. Details are in storage/error.log.</p>';
});

// Base path, so the app works both at "/" and inside a sub-folder such as "/crm"
$scriptFile = str_replace('\\', '/', (string) realpath($_SERVER['SCRIPT_FILENAME']));
$relative   = substr($scriptFile, strlen(str_replace('\\', '/', (string) realpath(ROOT))));
define('BASE', rtrim(substr($_SERVER['SCRIPT_NAME'], 0, -strlen($relative)), '/'));

header_remove('X-Powered-By');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; frame-ancestors 'none'; form-action 'self'");
header('Cache-Control: no-store');

session_name('crm_session');
session_set_cookie_params([
    'path'     => BASE . '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);
ini_set('session.use_strict_mode', '1');
session_start();

require ROOT . '/config/database.php';
require ROOT . '/includes/functions.php';
require ROOT . '/includes/Auth.php';
require ROOT . '/includes/NotificationService.php';

$db = Database::connection($config['db']);
// Company-wide settings (Settings > System) override the config file
$tz = setting($db, 'timezone');
if ($tz !== '' && $tz !== $config['timezone'] && in_array($tz, DateTimeZone::listIdentifiers(), true)) {
    date_default_timezone_set($tz);
    $db->exec("SET time_zone = '" . date('P') . "'");
}
$config['session_idle_minutes'] = max(5, min(480, (int) setting($db, 'session_idle_minutes', (string) $config['session_idle_minutes'])));
$auth = new Auth($db, $config);

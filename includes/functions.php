<?php
/** Small reusable helpers. */

/** Escape for HTML output (XSS protection). */
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = ''): string
{
    return BASE . '/' . ltrim($path, '/');
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

function csrf_token(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . csrf_token() . '">';
}

/** Call at the top of every POST handler. */
function csrf_verify(): void
{
    $sent = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(419);
        exit('Your form has expired. Please go back, refresh the page and try again.');
    }
}

function is_post(): bool
{
    return $_SERVER['REQUEST_METHOD'] === 'POST';
}

/** Read a trimmed string from POST (arrays are rejected). */
function post(string $key): string
{
    $v = $_POST[$key] ?? '';
    return is_string($v) ? trim($v) : '';
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function log_activity(PDO $db, ?int $userId, string $action, string $description): void
{
    $db->prepare('INSERT INTO activity_logs (user_id, action, description, ip_address, user_agent) VALUES (?,?,?,?,?)')
       ->execute([$userId, $action, mb_substr($description, 0, 255), $_SERVER['REMOTE_ADDR'] ?? null,
                  mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255)]);
}

function setting(PDO $db, string $key, string $default = ''): string
{
    static $all = null;
    $all ??= $db->query('SELECT setting_key, setting_value FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);
    return (string) ($all[$key] ?? $default);
}

function save_setting(PDO $db, string $key, string $value): void
{
    $db->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)')->execute([$key, $value]);
}

/** Returns an error message, or null when the password is acceptable. */
function password_problem(string $password, string $confirm): ?string
{
    if (strlen($password) < 8 || strlen($password) > 72) return 'Password must be 8 to 72 characters.';
    if (!preg_match('/[a-z]/', $password) || !preg_match('/[A-Z]/', $password) || !preg_match('/\d/', $password)) {
        return 'Use at least one capital letter, one small letter and one number.';
    }
    return $password === $confirm ? null : 'Password and confirmation do not match.';
}

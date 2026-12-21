<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require ROOT . '/includes/auth_layout.php';

$error = $success = null;
if (is_post()) {
    csrf_verify();
    $email = post('email');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Enter a valid email address.';
    } elseif ($config['env'] !== 'local' && $config['app_url'] === '') {
        $error = 'Password reset is not configured. Please contact the administrator.';
    } else {
        // At most one new link every 2 minutes per account
        $s = $db->prepare("SELECT id FROM users WHERE email = ? AND status = 'active' AND deleted_at IS NULL
                           AND (reset_expires_at IS NULL OR reset_expires_at < ?)");
        $s->execute([$email, date('Y-m-d H:i:s', time() + 28 * 60)]);
        if ($userId = $s->fetchColumn()) {
            $token = bin2hex(random_bytes(32));
            $db->prepare('UPDATE users SET reset_token_hash = ?, reset_expires_at = ? WHERE id = ?')
                ->execute([hash('sha256', $token), date('Y-m-d H:i:s', time() + 30 * 60), $userId]);
            // Never build email links from the Host header in production
            $base = $config['app_url'] !== '' ? rtrim($config['app_url'], '/') : 'http://localhost' . BASE;
            $link = $base . '/auth/reset_password.php?token=' . $token;
            if ($config['env'] === 'local') {
                file_put_contents(ROOT . '/storage/mail.log', date('c') . " {$email} {$link}\n", FILE_APPEND);
            } else {
                mail($email, 'Reset your CRM password', "Open this link within 30 minutes:\n{$link}", 'From: ' . preg_replace('/[\r\n]+/', '', ($n = setting($db, 'mail_from_name')) !== '' ? $n . ' <' . (setting($db, 'mail_from_email') ?: $config['mail_from']) . '>' : (setting($db, 'mail_from_email') ?: $config['mail_from'])));
            }
        }
        $success = 'If that account exists, a reset link has been sent.'
            . ($config['env'] === 'local' ? ' (Local mode: see storage/mail.log)' : '');
    }
}
auth_page_start('Forgot password', $error, $success); ?>
<form method="post">
    <?= csrf_field() ?>
    <label class="form-label" for="email">Account email</label>
    <input class="form-control mb-3" type="email" id="email" name="email" required autofocus>
    <button class="btn btn-primary w-100 mb-3">Send reset link</button>
    <a href="<?= url('login.php') ?>">Back to sign in</a>
</form>
<?php auth_page_end();

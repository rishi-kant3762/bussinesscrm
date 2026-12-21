<?php

/** Login, session checks and role-based access control. */
final class Auth
{
    private const MAX_ATTEMPTS = 5;      // per email + IP
    private const LOCK_MINUTES = 15;
    private ?array $user = null;
    private array $permissions = [];

    public function __construct(private PDO $db, private array $config)
    {
        $this->resume();
    }

    /** Restore the logged-in user and re-check the account on every request. */
    private function resume(): void
    {
        if (empty($_SESSION['uid'])) return;

        $idle = $this->config['session_idle_minutes'] * 60;
        $stmt = $this->db->prepare(
            "SELECT u.*, r.name AS role_name, r.slug AS role_slug FROM users u JOIN roles r ON r.id = u.role_id
             WHERE u.id = ? AND u.status = 'active' AND u.deleted_at IS NULL"
        );
        $stmt->execute([$_SESSION['uid']]);
        $user = $stmt->fetch();

        if (!$user || $user['session_version'] !== ($_SESSION['ver'] ?? null) || time() - ($_SESSION['seen'] ?? 0) > $idle) {
            $_SESSION = [];
            session_regenerate_id(true);
            return;
        }
        $_SESSION['seen'] = time();
        $this->user = $user;

        $p = $this->db->prepare("SELECT CONCAT(p.module,'.',p.action) FROM role_permissions rp
                                 JOIN permissions p ON p.id = rp.permission_id WHERE rp.role_id = ?");
        $p->execute([$user['role_id']]);
        $this->permissions = array_flip($p->fetchAll(PDO::FETCH_COLUMN));
    }

    /** Returns null on success, otherwise an error message. */
    public function attempt(string $email, string $password): ?string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $since = date('Y-m-d H:i:s', time() - self::LOCK_MINUTES * 60);
        $desc = mb_substr('Failed login: ' . $email, 0, 255);

        $c = $this->db->prepare("SELECT COUNT(*) FROM activity_logs
                                 WHERE action = 'login_failed' AND ip_address = ? AND description = ? AND created_at >= ?");
        $c->execute([$ip, $desc, $since]);
        if ($c->fetchColumn() >= self::MAX_ATTEMPTS) {
            return 'Too many failed attempts. Try again after ' . self::LOCK_MINUTES . ' minutes.';
        }

        $stmt = $this->db->prepare('SELECT id, password_hash, session_version, status FROM users WHERE email = ? AND deleted_at IS NULL');
        $stmt->execute([$email]);
        $u = $stmt->fetch();

        // Always verify a hash, so response time does not reveal whether the email exists
        $hash = $u['password_hash'] ?? '$2y$10$usesomesillystringforsalt$';
        if (!password_verify($password, $hash) || !$u || $u['status'] !== 'active') {
            log_activity($this->db, $u ? (int) $u['id'] : null, 'login_failed', $desc);
            return 'Invalid email or password.';
        }

        session_regenerate_id(true);
        $_SESSION = ['uid' => $u['id'], 'ver' => $u['session_version'], 'seen' => time()];
        $this->db->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$u['id']]);
        log_activity($this->db, (int) $u['id'], 'login', 'Logged in');
        return null;
    }

    public function logout(): void
    {
        if ($this->user) log_activity($this->db, $this->id(), 'logout', 'Logged out');
        $_SESSION = [];
        $p = session_get_cookie_params();
        setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $p['path'], 'httponly' => true, 'samesite' => 'Lax']);
        session_destroy();
    }

    public function check(): bool
    {
        return $this->user !== null;
    }
    public function user(): ?array
    {
        return $this->user;
    }
    public function id(): int
    {
        return (int) ($this->user['id'] ?? 0);
    }
    public function can(string $permission): bool
    {
        return isset($this->permissions[$permission]);
    }

    /** Page guard: login, forced password change and (optionally) a permission. */
    public function require(?string $permission = null, bool $allowPendingPassword = false): void
    {
        if (!$this->check()) redirect('login.php');
        if (!$allowPendingPassword && $this->user['must_change_password']) redirect('auth/change_password.php');
        if ($permission !== null && !$this->can($permission)) {
            http_response_code(403);
            exit('403 - You do not have permission to view this page.');
        }
    }
}

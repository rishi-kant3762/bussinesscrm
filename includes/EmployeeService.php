<?php
/** Employee (user) accounts: validation, safe role handling and performance figures. */
final class EmployeeService
{
    public function __construct(private PDO $db, private Auth $auth) {}

    private function isAdmin(): bool { return $this->auth->user()['role_slug'] === 'admin'; }

    /** Roles the current user may hand out. Only an admin can create admins. */
    public function roles(): array
    {
        $sql = 'SELECT id, name FROM roles' . ($this->isAdmin() ? '' : " WHERE slug <> 'admin'") . ' ORDER BY id';
        return $this->db->query($sql)->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    /** Null when missing, or when it is an admin account and the viewer is not an admin. */
    public function find(int $id): ?array
    {
        $s = $this->db->prepare('SELECT u.*, r.name role_name, r.slug role_slug FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? AND u.deleted_at IS NULL');
        $s->execute([$id]);
        $u = $s->fetch();
        return $u && ($this->isAdmin() || $u['role_slug'] !== 'admin') ? $u : null;
    }

    private function otherActiveAdmins(int $exceptId): int
    {
        $s = $this->db->prepare("SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id
                                 WHERE r.slug = 'admin' AND u.status = 'active' AND u.deleted_at IS NULL AND u.id <> ?");
        $s->execute([$exceptId]);
        return (int) $s->fetchColumn();
    }

    /** @return array{0: array, 1: array} */
    public function validate(array $in, ?array $existing = null): array
    {
        $errors = [];
        $get = fn(string $k) => is_string($in[$k] ?? null) ? trim($in[$k]) : '';
        $self = $existing && (int) $existing['id'] === $this->auth->id();
        $data = ['full_name' => $get('full_name'), 'email' => strtolower($get('email')), 'mobile' => $get('mobile'),
                 'department' => $get('department'), 'designation' => $get('designation'),
                 'role_id' => $get('role_id'), 'status' => $get('status') ?: 'active'];

        if ($data['full_name'] === '' || mb_strlen($data['full_name']) > 100) $errors['full_name'] = 'Name is required (max 100 characters).';
        if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL) || strlen($data['email']) > 150) $errors['email'] = 'Enter a valid email.';
        if ($data['mobile'] !== '') {
            $data['mobile'] = preg_replace('/[\s\-().]/', '', $data['mobile']);
            if (!preg_match('/^\+?\d{7,15}$/', $data['mobile'])) $errors['mobile'] = 'Mobile must have 7 to 15 digits.';
        }
        foreach (['department' => 80, 'designation' => 80] as $k => $max) if (mb_strlen($data[$k]) > $max) $errors[$k] = 'Too long.';
        if (!in_array($data['status'], ['active', 'inactive'], true)) $errors['status'] = 'Invalid status.';

        $roles = $this->roles();
        if ($self) { $data['role_id'] = (string) $existing['role_id']; $data['status'] = 'active'; }   // no self-escalation or lock-out
        elseif (!isset($roles[$data['role_id']]) && $data['role_id'] !== (string) ($existing['role_id'] ?? '')) $errors['role_id'] = 'Choose a role.';

        $id = (int) ($existing['id'] ?? 0);
        foreach (['email', 'mobile'] as $k) {
            if (isset($errors[$k]) || $data[$k] === '') continue;
            $s = $this->db->prepare("SELECT deleted_at FROM users WHERE $k = ? AND id <> ?");
            $s->execute([$data[$k], $id]);
            if ($row = $s->fetch()) $errors[$k] = $row['deleted_at'] ? "This $k belonged to a removed employee." : "Another employee already uses this $k.";
        }
        if ($existing && $existing['role_slug'] === 'admin' && !isset($errors['role_id'])
            && ($data['role_id'] !== (string) $existing['role_id'] || $data['status'] !== 'active') && $this->otherActiveAdmins($id) === 0) {
            $errors['role_id'] = 'There must always be one active Admin.';
        }

        $data['password'] = '';
        if (!$self) {
            $pw = is_string($in['password'] ?? null) ? $in['password'] : '';
            if ($pw !== '' || !$existing) {
                if ($e = password_problem($pw, is_string($in['confirm'] ?? null) ? $in['confirm'] : '')) $errors['password'] = $e;
                else $data['password'] = $pw;
            }
        }
        return [$data, $errors];
    }

    public function create(array $d): int
    {
        $this->db->prepare('INSERT INTO users (role_id, full_name, email, password_hash, mobile, department, designation, status, must_change_password)
                            VALUES (?,?,?,?,?,?,?,?,1)')
                 ->execute([$d['role_id'], $d['full_name'], $d['email'], password_hash($d['password'], PASSWORD_DEFAULT),
                            $d['mobile'] ?: null, $d['department'] ?: null, $d['designation'] ?: null, $d['status']]);
        $id = (int) $this->db->lastInsertId();
        $this->log($id, 'employee_created', 'Employee added: ' . $d['full_name']);
        return $id;
    }

    public function update(array $existing, array $d): void
    {
        $id = (int) $existing['id'];
        $sets = ['role_id = ?', 'full_name = ?', 'email = ?', 'mobile = ?', 'department = ?', 'designation = ?', 'status = ?'];
        $args = [$d['role_id'], $d['full_name'], $d['email'], $d['mobile'] ?: null, $d['department'] ?: null, $d['designation'] ?: null, $d['status']];
        $security = (string) $existing['role_id'] !== (string) $d['role_id'] || $existing['status'] !== $d['status'] || $d['password'] !== '';
        if ($d['password'] !== '') {
            $sets[] = 'password_hash = ?'; $args[] = password_hash($d['password'], PASSWORD_DEFAULT);
            $sets[] = 'must_change_password = 1';
        }
        if ($security) $sets[] = 'session_version = session_version + 1';      // signs the person out everywhere
        $this->db->prepare('UPDATE users SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute([...$args, $id]);
        $this->log($id, 'employee_updated', 'Employee updated: ' . $d['full_name'] . ($d['password'] !== '' ? ' (password reset)' : ''));
    }

    /** @return ?string error message, null on success */
    public function setStatus(int $id, string $status): ?string
    {
        if (!($u = $this->find($id))) return 'Employee not found.';
        if ($id === $this->auth->id()) return 'You cannot change your own status.';
        if ($status === 'inactive' && $u['role_slug'] === 'admin' && $this->otherActiveAdmins($id) === 0) return 'There must always be one active Admin.';
        $this->db->prepare('UPDATE users SET status = ?, session_version = session_version + 1 WHERE id = ?')->execute([$status, $id]);
        $this->log($id, 'employee_status', "{$u['full_name']} marked $status");
        return null;
    }

    public function delete(int $id): ?string
    {
        if (!($u = $this->find($id))) return 'Employee not found.';
        if ($id === $this->auth->id()) return 'You cannot delete your own account.';
        if ($u['role_slug'] === 'admin' && $u['status'] === 'active' && $this->otherActiveAdmins($id) === 0) return 'There must always be one active Admin.';
        $this->db->prepare("UPDATE users SET deleted_at = NOW(), status = 'inactive', mobile = NULL, session_version = session_version + 1 WHERE id = ?")->execute([$id]);
        $this->log($id, 'employee_deleted', 'Employee removed: ' . $u['full_name']);
        return null;
    }

    private function log(int $id, string $action, string $text): void
    {
        $this->db->prepare("INSERT INTO activity_logs (user_id, action, entity_type, entity_id, description, ip_address) VALUES (?,?,'employee',?,?,?)")
                 ->execute([$this->auth->id(), $action, $id, mb_substr($text, 0, 255), $_SERVER['REMOTE_ADDR'] ?? null]);
    }

    /** Counts for records created (follow-ups: scheduled) inside the optional date range. */
    public function performance(int $id, string $from = '', string $to = ''): array
    {
        $range = function (string $col) use ($from, $to): array {
            $sql = ''; $args = [];
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) { $sql .= " AND $col >= ?"; $args[] = "$from 00:00:00"; }
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) { $sql .= " AND $col <= ?"; $args[] = "$to 23:59:59"; }
            return [$sql, $args];
        };
        $one = function (string $sql, string $col) use ($id, $range): array {
            [$r, $a] = $range($col);
            $s = $this->db->prepare($sql . $r);
            $s->execute([$id, ...$a]);
            return array_map('floatval', $s->fetch());
        };
        $lead = $one('SELECT COUNT(*) total, COALESCE(SUM(s.is_won),0) won, COALESCE(SUM(s.is_lost),0) lost FROM leads l
                      JOIN lead_statuses s ON s.id = l.status_id WHERE l.deleted_at IS NULL AND l.assigned_to = ?', 'l.created_at');
        $task = $one("SELECT COUNT(*) total, COALESCE(SUM(status='completed'),0) done,
                      COALESCE(SUM(due_date < CURDATE() AND status IN ('pending','in_progress')),0) overdue FROM tasks WHERE deleted_at IS NULL AND assigned_to = ?", 'created_at');
        $fu = $one("SELECT COUNT(*) total, COALESCE(SUM(status='completed'),0) done,
                    COALESCE(SUM(status='pending' AND followup_at < NOW()),0) overdue FROM followups WHERE deleted_at IS NULL AND assigned_to = ?", 'followup_at');
        $deal = $one("SELECT COUNT(*) total, COALESCE(SUM(stage='won'),0) won, COALESCE(SUM(stage NOT IN ('won','lost')),0) open,
                      COALESCE(SUM(CASE WHEN stage='won' THEN value END),0) won_value FROM deals WHERE deleted_at IS NULL AND assigned_to = ?", 'created_at');
        return ['leads' => $lead, 'tasks' => $task, 'followups' => $fu, 'deals' => $deal,
                'conversion' => $lead['total'] > 0 ? round($lead['won'] / $lead['total'] * 100, 1) : 0];
    }
}

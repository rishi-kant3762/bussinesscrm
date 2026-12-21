<?php
/** In-app notifications: creation, reminders and the unread counter. */
final class NotificationService
{
    public const ICONS = ['lead_new' => 'person-plus', 'lead_assigned' => 'person-check', 'followup_reminder' => 'telephone', 'task_reminder' => 'alarm',
                          'task_assigned' => 'check2-square', 'deal_won' => 'trophy', 'payment' => 'cash-coin', 'import' => 'upload'];

    public function __construct(private PDO $db, private Auth $auth) {}

    public function add(int $userId, string $type, string $title, ?string $message = null, ?string $link = null, bool $skipSelf = true): void
    {
        if ($userId <= 0 || ($skipSelf && $userId === $this->auth->id())) return;
        $this->db->prepare('INSERT INTO notifications (user_id, type, title, message, link) VALUES (?,?,?,?,?)')
                 ->execute([$userId, $type, mb_substr($title, 0, 180), $message === null ? null : mb_substr($message, 0, 255), $link]);
    }

    /** Admins and managers. */
    public function managers(): array
    {
        return array_map('intval', $this->db->query("SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id
            WHERE r.slug IN ('admin','manager') AND u.status = 'active' AND u.deleted_at IS NULL")->fetchAll(PDO::FETCH_COLUMN));
    }

    private function many(array $ids, string $type, string $title, ?string $msg, ?string $link): void
    {
        foreach (array_unique($ids) as $id) $this->add((int) $id, $type, $title, $msg, $link);
    }

    public function newLead(int $id, string $code, string $name, int $assignedTo): void
    {
        $link = 'modules/leads/view.php?id=' . $id;
        $this->many(array_diff($this->managers(), [$assignedTo]), 'lead_new', 'New lead: ' . $name, $code . ' was added by ' . ($this->auth->user()['full_name'] ?? 'someone'), $link);
        $this->add($assignedTo, 'lead_assigned', 'Lead assigned to you: ' . $name, $code, $link);
    }

    public function leadAssigned(int $userId, int $id, string $code, string $name): void
    {
        $this->add($userId, 'lead_assigned', 'Lead assigned to you: ' . $name, $code, 'modules/leads/view.php?id=' . $id);
    }

    public function taskAssigned(int $userId, int $id, string $title): void
    {
        $this->add($userId, 'task_assigned', 'New task: ' . $title, null, 'modules/tasks/view.php?id=' . $id);
    }

    public function dealWon(int $id, string $name, float $value, int $assignedTo, string $currency): void
    {
        $this->many([...$this->managers(), $assignedTo], 'deal_won', 'Deal won: ' . $name, $currency . number_format($value, 2), 'modules/deals/view.php?id=' . $id);
    }

    public function paymentReceived(int $invoiceId, string $number, float $amount, int $createdBy, string $currency): void
    {
        $this->many([...$this->managers(), $createdBy], 'payment', 'Payment received: ' . $currency . number_format($amount, 2), 'Against ' . $number, 'modules/invoices/view.php?id=' . $invoiceId);
    }

    public function importDone(int $count): void
    {
        $this->many($this->managers(), 'import', $count . ' lead(s) imported', 'Imported by ' . ($this->auth->user()['full_name'] ?? 'someone'), 'modules/leads/index.php');
    }

    public function unread(): int
    {
        if (!$this->auth->check()) return 0;
        $s = $this->db->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL');
        $s->execute([$this->auth->id()]);
        return (int) $s->fetchColumn();
    }

    /** Follow-up and task reminders for the signed-in user. Each item is notified once. */
    public function tick(): void
    {
        if (!$this->auth->check() || time() - ($_SESSION['notif_tick'] ?? 0) < 300) return;
        $_SESSION['notif_tick'] = time();
        $me = $this->auth->id();
        $known = $this->db->prepare("SELECT link FROM notifications WHERE user_id = ? AND type IN ('followup_reminder','task_reminder') AND created_at >= NOW() - INTERVAL 30 DAY");
        $known->execute([$me]);
        $seen = array_flip($known->fetchAll(PDO::FETCH_COLUMN));

        if ($this->auth->can('followups.view')) {
            $s = $this->db->prepare("SELECT f.id, f.followup_at, COALESCE(c.full_name, l.full_name) person FROM followups f
                LEFT JOIN leads l ON l.id = f.lead_id LEFT JOIN customers c ON c.id = f.customer_id
                WHERE f.deleted_at IS NULL AND f.status = 'pending' AND f.assigned_to = ? AND f.followup_at <= NOW() + INTERVAL 1 HOUR AND f.followup_at >= NOW() - INTERVAL 7 DAY");
            $s->execute([$me]);
            foreach ($s->fetchAll() as $f) {
                $link = 'modules/followups/form.php?id=' . $f['id'] . '&due=' . date('YmdHi', strtotime($f['followup_at']));
                if (isset($seen[$link])) continue;
                $this->add($me, 'followup_reminder', (strtotime($f['followup_at']) < time() ? 'Overdue follow-up: ' : 'Follow-up due soon: ') . $f['person'],
                           date('d M Y, h:i A', strtotime($f['followup_at'])), $link, false);
            }
        }
        if ($this->auth->can('tasks.view')) {
            $s = $this->db->prepare("SELECT id, title, due_date FROM tasks WHERE deleted_at IS NULL AND assigned_to = ? AND status IN ('pending','in_progress')
                AND due_date <= CURDATE() + INTERVAL 1 DAY AND due_date >= CURDATE() - INTERVAL 7 DAY");
            $s->execute([$me]);
            foreach ($s->fetchAll() as $t) {
                $link = 'modules/tasks/view.php?id=' . $t['id'] . '&due=' . str_replace('-', '', $t['due_date']);
                if (isset($seen[$link])) continue;
                $when = $t['due_date'] < date('Y-m-d') ? 'Overdue task: ' : ($t['due_date'] === date('Y-m-d') ? 'Task due today: ' : 'Task due tomorrow: ');
                $this->add($me, 'task_reminder', $when . $t['title'], 'Due ' . date('d M Y', strtotime($t['due_date'])), $link, false);
            }
        }
    }

    /** Only internal pages may be opened from a notification. */
    public static function safeLink(?string $link): string
    {
        return $link !== null && preg_match('#^(modules/[A-Za-z0-9_/]+\.php(\?[A-Za-z0-9_=&%.-]*)?|dashboard\.php)$#', $link) ? $link : 'modules/notifications/index.php';
    }
}

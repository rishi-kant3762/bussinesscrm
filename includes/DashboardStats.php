<?php

/** All dashboard numbers, read live from the database and limited to what the user may see. */
final class DashboardStats
{
    private bool $all;

    public function __construct(private PDO $db, private Auth $auth)
    {
        $this->all = $auth->can('records.view_all');
    }

    /** SQL fragment restricting rows to the current user. The id is cast to int, so it is safe to inline. */
    private function own(string $column): string
    {
        return $this->all ? '' : " AND $column = " . $this->auth->id();
    }

    private function value(string $sql): float
    {
        return (float) $this->db->query($sql)->fetchColumn();
    }

    private function rows(string $sql): array
    {
        return $this->db->query($sql)->fetchAll();
    }

    /** Summary cards: [label, value, icon, permission] */
    public function cards(string $currency): array
    {
        $lead = 'FROM leads l JOIN lead_statuses s ON s.id = l.status_id WHERE l.deleted_at IS NULL' . $this->own('l.assigned_to');
        $total = $this->value("SELECT COUNT(*) $lead");
        $won = $this->value("SELECT COUNT(*) $lead AND s.is_won = 1");
        $pay = 'FROM payments WHERE deleted_at IS NULL';
        $money = fn(float $v) => $currency . number_format($v, 2);

        $cards = [
            ['Total Leads', number_format($total), 'person-lines-fill', 'leads.view'],
            ['New Leads', number_format($this->value("SELECT COUNT(*) $lead AND s.name = 'New'")), 'person-plus', 'leads.view'],
            ['Total Customers', number_format($this->value('SELECT COUNT(*) FROM customers WHERE deleted_at IS NULL' . $this->own('assigned_to'))), 'people', 'customers.view'],
            ['Active Deals', number_format($this->value("SELECT COUNT(*) FROM deals WHERE deleted_at IS NULL AND stage NOT IN ('won','lost')" . $this->own('assigned_to'))), 'kanban', 'deals.view'],
            ['Pending Follow-ups', number_format($this->value("SELECT COUNT(*) FROM followups WHERE deleted_at IS NULL AND status = 'pending'" . $this->own('assigned_to'))), 'telephone', 'followups.view'],
            ["Today's Tasks", number_format($this->value("SELECT COUNT(*) FROM tasks WHERE deleted_at IS NULL AND due_date = CURDATE() AND status NOT IN ('completed','cancelled')" . $this->own('assigned_to'))), 'check2-square', 'tasks.view'],
            ['Total Revenue', $money($this->value("SELECT COALESCE(SUM(amount),0) $pay")), 'wallet2', 'payments.view'],
            ['Monthly Revenue', $money($this->value("SELECT COALESCE(SUM(amount),0) $pay AND payment_date >= DATE_FORMAT(CURDATE(),'%Y-%m-01') AND payment_date < DATE_FORMAT(CURDATE(),'%Y-%m-01') + INTERVAL 1 MONTH")), 'graph-up-arrow', 'payments.view'],
            ['Lead Conversion Rate', ($total > 0 ? round($won / $total * 100, 1) : 0) . '%', 'percent', 'leads.view'],
        ];
        return array_values(array_filter($cards, fn($c) => $this->auth->can($c[3])));
    }

    public function charts(): array
    {
        $out = [];
        if ($this->auth->can('payments.view')) {
            $data = $this->db->query("SELECT DATE_FORMAT(payment_date,'%Y-%m') m, SUM(amount) t FROM payments
                WHERE deleted_at IS NULL AND payment_date >= DATE_FORMAT(CURDATE() - INTERVAL 11 MONTH,'%Y-%m-01') GROUP BY m")->fetchAll(PDO::FETCH_KEY_PAIR);
            $labels = $values = [];
            $start = new DateTime('first day of this month -11 months');
            for ($i = 0; $i < 12; $i++, $start->modify('+1 month')) {
                $labels[] = $start->format('M y');
                $values[] = (float) ($data[$start->format('Y-m')] ?? 0);
            }
            $out['revenue'] = ['labels' => $labels, 'values' => $values, 'empty' => array_sum($values) == 0];
        }
        $pack = fn(array $r) => ['labels' => array_column($r, 'label'), 'values' => array_map('floatval', array_column($r, 'total')), 'empty' => !$r];
        if ($this->auth->can('leads.view')) {
            $out['source'] = $pack($this->rows("SELECT COALESCE(s.name,'Not set') label, COUNT(*) total FROM leads l
                LEFT JOIN lead_sources s ON s.id = l.source_id WHERE l.deleted_at IS NULL" . $this->own('l.assigned_to') . ' GROUP BY label ORDER BY total DESC'));
        }
        if ($this->auth->can('deals.view')) {
            $out['sales'] = $pack($this->rows("SELECT u.full_name label, SUM(d.value) total FROM deals d JOIN users u ON u.id = d.assigned_to
                WHERE d.deleted_at IS NULL AND d.stage = 'won'" . $this->own('d.assigned_to') . ' GROUP BY u.id, u.full_name ORDER BY total DESC LIMIT 10'));
        }
        return $out;
    }

    public function recentLeads(): array
    {
        return $this->rows('SELECT l.full_name, l.company_name, s.name status, s.color FROM leads l
            JOIN lead_statuses s ON s.id = l.status_id WHERE l.deleted_at IS NULL' . $this->own('l.assigned_to') . ' ORDER BY l.id DESC LIMIT 6');
    }

    /** Pending follow-ups: overdue first, then upcoming. */
    public function followups(): array
    {
        return $this->rows("SELECT f.followup_at, COALESCE(l.full_name, c.full_name, 'Unlinked') name, f.followup_at < NOW() overdue
            FROM followups f LEFT JOIN leads l ON l.id = f.lead_id LEFT JOIN customers c ON c.id = f.customer_id
            WHERE f.deleted_at IS NULL AND f.status = 'pending'" . $this->own('f.assigned_to') . ' ORDER BY f.followup_at LIMIT 6');
    }

    public function activities(): array
    {
        return $this->rows('SELECT a.description, a.created_at, u.full_name FROM activity_logs a LEFT JOIN users u ON u.id = a.user_id
            WHERE a.action <> \'login_failed\'' . $this->own('a.user_id') . ' ORDER BY a.id DESC LIMIT 8');
    }
}

<?php
/** The nine business reports. Each returns columns, rows and an optional totals row. */
final class ReportService
{
    public const REPORTS = [
        'daily-leads'         => ['Daily Leads Report', 'Leads created each day', 'calendar-day'],
        'monthly-leads'       => ['Monthly Leads Report', 'Leads, wins and losses by month', 'calendar-month'],
        'employee-performance' => ['Employee Performance Report', 'Leads, tasks, follow-ups and deals per employee', 'person-badge'],
        'lead-conversion'     => ['Lead Conversion Report', 'Conversion rate by lead source', 'funnel'],
        'sales'               => ['Sales Report', 'Invoices raised in the period', 'receipt'],
        'revenue'             => ['Revenue Report', 'Payments received by month and method', 'graph-up-arrow'],
        'followups'           => ['Follow-up Report', 'Completed, pending and overdue follow-ups', 'telephone'],
        'customers'           => ['Customer Report', 'Customers with invoiced, paid and pending amounts', 'people'],
        'pending-payments'    => ['Pending Payment Report', 'Unpaid and partly paid invoices', 'hourglass-split'],
    ];
    private const LIMIT = 5000;

    public function __construct(private PDO $db) {}

    private function range(string $col, string $from, string $to, bool $dateOnly = false): array
    {
        $sql = ''; $a = [];
        if ($from !== '') { $sql .= " AND $col >= ?"; $a[] = $dateOnly ? $from : "$from 00:00:00"; }
        if ($to !== '') { $sql .= " AND $col <= ?"; $a[] = $dateOnly ? $to : "$to 23:59:59"; }
        return [$sql, $a];
    }

    private function q(string $sql, array $args = []): array
    {
        $s = $this->db->prepare($sql);
        $s->execute($args);
        return $s->fetchAll(PDO::FETCH_NUM);
    }

    private static function pct($part, $whole): float { return $whole > 0 ? round($part / $whole * 100, 1) : 0.0; }

    /** Sums the int/money columns; $skip = columns left blank. */
    private static function totals(array $cols, array $rows, array $skip = []): array
    {
        $t = [];
        foreach ($cols as $i => [, $type]) {
            if ($i === 0) $t[] = 'Total';
            elseif (!in_array($i, $skip, true) && in_array($type, ['int', 'money'], true)) $t[] = array_sum(array_column($rows, $i));
            else $t[] = '';
        }
        return $t;
    }

    public function run(string $key, string $from, string $to): ?array
    {
        if (!isset(self::REPORTS[$key])) return null;
        $title = self::REPORTS[$key][0];
        $m = 'r' . str_replace('-', '', ucwords($key, '-'));
        [$columns, $rows, $totals] = $this->$m($from, $to);
        return ['title' => $title, 'columns' => $columns, 'rows' => $rows, 'totals' => $totals];
    }

    private function rDailyLeads(string $from, string $to): array
    {
        [$r, $a] = $this->range('l.created_at', $from, $to);
        $rows = array_map(fn($x) => [$x[0], (int) $x[1], (int) $x[2], (int) $x[3]], $this->q(
            "SELECT DATE(l.created_at) d, COUNT(*), SUM(l.assigned_to IS NOT NULL), SUM(s.is_won) FROM leads l
             JOIN lead_statuses s ON s.id = l.status_id WHERE l.deleted_at IS NULL$r GROUP BY d ORDER BY d DESC LIMIT " . self::LIMIT, $a));
        $cols = [['Date', 'date'], ['New leads', 'int'], ['Assigned', 'int'], ['Won', 'int']];
        return [$cols, $rows, self::totals($cols, $rows)];
    }

    private function rMonthlyLeads(string $from, string $to): array
    {
        [$r, $a] = $this->range('l.created_at', $from, $to);
        $rows = array_map(fn($x) => [$x[0], (int) $x[1], (int) $x[2], (int) $x[3], self::pct($x[2], $x[1])], $this->q(
            "SELECT DATE_FORMAT(l.created_at, '%Y-%m') m, COUNT(*), SUM(s.is_won), SUM(s.is_lost) FROM leads l
             JOIN lead_statuses s ON s.id = l.status_id WHERE l.deleted_at IS NULL$r GROUP BY m ORDER BY m DESC", $a));
        $cols = [['Month', 'month'], ['Leads', 'int'], ['Won', 'int'], ['Lost', 'int'], ['Conversion', 'percent']];
        $t = self::totals($cols, $rows, [4]);
        $t[4] = self::pct($t[2] ?: 0, $t[1] ?: 0);
        return [$cols, $rows, $t];
    }

    private function rEmployeePerformance(string $from, string $to): array
    {
        $parts = [];
        $args = [];
        $sub = function (string $sql, string $col) use (&$args, $from, $to): string {
            [$r, $a] = $this->range($col, $from, $to);
            array_push($args, ...$a);
            return "($sql$r)";
        };
        $own = fn(string $t) => "WHERE $t.assigned_to = u.id AND $t.deleted_at IS NULL";
        $sql = 'SELECT u.full_name, r.name, '
            . $sub("SELECT COUNT(*) FROM leads l {$own('l')}", 'l.created_at') . ', '
            . $sub("SELECT COUNT(*) FROM leads l JOIN lead_statuses s ON s.id = l.status_id {$own('l')} AND s.is_won = 1", 'l.created_at') . ', '
            . $sub("SELECT COUNT(*) FROM tasks t {$own('t')}", 't.created_at') . ', '
            . $sub("SELECT COUNT(*) FROM tasks t {$own('t')} AND t.status = 'completed'", 't.created_at') . ', '
            . $sub("SELECT COUNT(*) FROM followups f {$own('f')}", 'f.followup_at') . ', '
            . $sub("SELECT COUNT(*) FROM followups f {$own('f')} AND f.status = 'completed'", 'f.followup_at') . ', '
            . $sub("SELECT COUNT(*) FROM deals d {$own('d')} AND d.stage = 'won'", 'd.created_at') . ', '
            . $sub("SELECT COALESCE(SUM(d.value),0) FROM deals d {$own('d')} AND d.stage = 'won'", 'd.created_at')
            . ' FROM users u JOIN roles r ON r.id = u.role_id WHERE u.deleted_at IS NULL ORDER BY u.full_name';
        $rows = array_map(fn($x) => [$x[0], $x[1], (int) $x[2], (int) $x[3], self::pct($x[3], $x[2]), (int) $x[4], (int) $x[5], (int) $x[6], (int) $x[7], (int) $x[8], (float) $x[9]], $this->q($sql, $args));
        $cols = [['Employee', 'text'], ['Role', 'text'], ['Leads', 'int'], ['Won leads', 'int'], ['Conversion', 'percent'], ['Tasks', 'int'], ['Tasks done', 'int'],
                 ['Follow-ups', 'int'], ['Follow-ups done', 'int'], ['Deals won', 'int'], ['Won value', 'money']];
        $t = self::totals($cols, $rows, [1, 4]);
        $t[4] = self::pct($t[3] ?: 0, $t[2] ?: 0);
        return [$cols, $rows, $t];
    }

    private function rLeadConversion(string $from, string $to): array
    {
        [$r, $a] = $this->range('l.created_at', $from, $to);
        $rows = array_map(fn($x) => [$x[0], (int) $x[1], (int) $x[2], (int) $x[3], (int) $x[1] - (int) $x[2] - (int) $x[3], self::pct($x[2], $x[1])], $this->q(
            "SELECT COALESCE(src.name, 'Not set'), COUNT(*), SUM(s.is_won), SUM(s.is_lost) FROM leads l JOIN lead_statuses s ON s.id = l.status_id
             LEFT JOIN lead_sources src ON src.id = l.source_id WHERE l.deleted_at IS NULL$r GROUP BY src.id, src.name ORDER BY COUNT(*) DESC", $a));
        $cols = [['Lead source', 'text'], ['Leads', 'int'], ['Won', 'int'], ['Lost', 'int'], ['Open', 'int'], ['Conversion', 'percent']];
        $t = self::totals($cols, $rows, [5]);
        $t[5] = self::pct($t[2] ?: 0, $t[1] ?: 0);
        return [$cols, $rows, $t];
    }

    private function rSales(string $from, string $to): array
    {
        [$r, $a] = $this->range('d.invoice_date', $from, $to, true);
        $rows = array_map(fn($x) => [$x[0], $x[1], $x[2], (float) $x[3], (float) $x[4], (float) $x[5], (float) $x[6], (float) $x[7], round((float) $x[6] - (float) $x[7], 2), ucfirst($x[8])], $this->q(
            "SELECT d.invoice_number, d.invoice_date, c.full_name, d.subtotal, d.discount, d.tax, d.total,
               (SELECT COALESCE(SUM(p.amount),0) FROM payments p WHERE p.invoice_id = d.id AND p.deleted_at IS NULL), d.payment_status
             FROM invoices d JOIN customers c ON c.id = d.customer_id WHERE d.deleted_at IS NULL AND d.payment_status <> 'cancelled'$r
             ORDER BY d.invoice_date DESC, d.id DESC LIMIT " . self::LIMIT, $a));
        $cols = [['Invoice', 'text'], ['Date', 'date'], ['Customer', 'text'], ['Subtotal', 'money'], ['Discount', 'money'], ['Tax', 'money'], ['Total', 'money'], ['Paid', 'money'], ['Balance', 'money'], ['Status', 'text']];
        return [$cols, $rows, self::totals($cols, $rows)];
    }

    private function rRevenue(string $from, string $to): array
    {
        [$r, $a] = $this->range('p.payment_date', $from, $to, true);
        $methods = ['cash', 'bank_transfer', 'upi', 'card', 'cheque', 'online', 'other'];
        $sums = implode(', ', array_map(fn($m) => "SUM(CASE WHEN p.method = '$m' THEN p.amount ELSE 0 END)", $methods));
        $rows = array_map(fn($x) => [$x[0], (int) $x[1], ...array_map('floatval', array_slice($x, 2))], $this->q(
            "SELECT DATE_FORMAT(p.payment_date, '%Y-%m') m, COUNT(*), SUM(p.amount), $sums FROM payments p WHERE p.deleted_at IS NULL$r GROUP BY m ORDER BY m DESC", $a));
        $cols = [['Month', 'month'], ['Payments', 'int'], ['Total received', 'money'], ['Cash', 'money'], ['Bank transfer', 'money'], ['UPI', 'money'], ['Card', 'money'], ['Cheque', 'money'], ['Online', 'money'], ['Other', 'money']];
        return [$cols, $rows, self::totals($cols, $rows)];
    }

    private function rFollowups(string $from, string $to): array
    {
        [$r, $a] = $this->range('f.followup_at', $from, $to);
        $rows = array_map(fn($x) => [$x[0], (int) $x[1], (int) $x[2], (int) $x[3], (int) $x[4], (int) $x[5], self::pct($x[2], $x[1])], $this->q(
            "SELECT COALESCE(u.full_name, 'Unassigned'), COUNT(*), SUM(f.status = 'completed'), SUM(f.status = 'pending' AND f.followup_at >= NOW()),
               SUM(f.status = 'pending' AND f.followup_at < NOW()), SUM(f.status = 'cancelled')
             FROM followups f LEFT JOIN users u ON u.id = f.assigned_to WHERE f.deleted_at IS NULL$r GROUP BY f.assigned_to, u.full_name ORDER BY u.full_name", $a));
        $cols = [['Employee', 'text'], ['Follow-ups', 'int'], ['Completed', 'int'], ['Upcoming', 'int'], ['Overdue', 'int'], ['Cancelled', 'int'], ['Completion', 'percent']];
        $t = self::totals($cols, $rows, [6]);
        $t[6] = self::pct($t[2] ?: 0, $t[1] ?: 0);
        return [$cols, $rows, $t];
    }

    private function rCustomers(string $from, string $to): array
    {
        [$r, $a] = $this->range('c.created_at', $from, $to);
        $rows = array_map(fn($x) => [$x[0], (string) $x[1], $x[2], (string) $x[3], $x[4], (float) $x[5], (float) $x[6], round((float) $x[5] - (float) $x[6], 2)], $this->q(
            "SELECT c.full_name, c.company_name, c.phone, c.city, DATE(c.created_at),
               (SELECT COALESCE(SUM(i.total),0) FROM invoices i WHERE i.customer_id = c.id AND i.deleted_at IS NULL AND i.payment_status <> 'cancelled'),
               (SELECT COALESCE(SUM(p.amount),0) FROM payments p JOIN invoices i ON i.id = p.invoice_id WHERE i.customer_id = c.id AND p.deleted_at IS NULL AND i.deleted_at IS NULL)
             FROM customers c WHERE c.deleted_at IS NULL$r ORDER BY c.id DESC LIMIT " . self::LIMIT, $a));
        $cols = [['Customer', 'text'], ['Company', 'text'], ['Phone', 'text'], ['City', 'text'], ['Customer since', 'date'], ['Invoiced', 'money'], ['Paid', 'money'], ['Balance', 'money']];
        return [$cols, $rows, self::totals($cols, $rows)];
    }

    private function rPendingPayments(string $from, string $to): array
    {
        [$r, $a] = $this->range('d.invoice_date', $from, $to, true);
        $rows = array_map(fn($x) => [$x[0], $x[1], $x[2], $x[3], (float) $x[4], (float) $x[5], round((float) $x[4] - (float) $x[5], 2), max(0, (int) $x[6])], $this->q(
            "SELECT d.invoice_number, c.full_name, d.invoice_date, d.due_date, d.total,
               (SELECT COALESCE(SUM(p.amount),0) FROM payments p WHERE p.invoice_id = d.id AND p.deleted_at IS NULL), DATEDIFF(CURDATE(), d.due_date)
             FROM invoices d JOIN customers c ON c.id = d.customer_id WHERE d.deleted_at IS NULL AND d.payment_status IN ('unpaid','partial')$r
             ORDER BY d.due_date, d.id LIMIT " . self::LIMIT, $a));
        $cols = [['Invoice', 'text'], ['Customer', 'text'], ['Invoice date', 'date'], ['Due date', 'date'], ['Total', 'money'], ['Paid', 'money'], ['Balance', 'money'], ['Days overdue', 'int']];
        return [$cols, $rows, self::totals($cols, $rows, [7])];
    }

    /** Human text for one cell. Money has no symbol (the page / PDF says which currency). */
    public static function format($v, string $type): string
    {
        if ($v === '' || $v === null) return '';
        return match ($type) {
            'int' => number_format((float) $v),
            'money' => number_format((float) $v, 2),
            'percent' => rtrim(rtrim(number_format((float) $v, 1), '0'), '.') . '%',
            'date' => (($t = strtotime((string) $v)) !== false && preg_match('/^\d{4}-\d{2}-\d{2}/', (string) $v)) ? date('d M Y', $t) : (string) $v,
            'month' => preg_match('/^\d{4}-\d{2}$/', (string) $v) ? date('M Y', strtotime($v . '-01')) : (string) $v,
            default => (string) $v,
        };
    }
}

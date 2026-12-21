<?php
/** All lead business logic: visibility, validation, saving, filtering and history. */
final class LeadService
{
    /** form/import field => label */
    public const FIELDS = [
        'full_name' => 'Full Name', 'company_name' => 'Company Name', 'email' => 'Email', 'phone' => 'Phone Number',
        'whatsapp' => 'WhatsApp Number', 'website' => 'Website', 'country' => 'Country', 'state' => 'State',
        'city' => 'City', 'address' => 'Address', 'service_id' => 'Interested Service', 'source_id' => 'Lead Source',
        'budget' => 'Budget', 'priority' => 'Lead Priority', 'status_id' => 'Lead Status',
        'assigned_to' => 'Assigned Employee', 'description' => 'Description',
    ];
    private const MAX = ['full_name' => 100, 'company_name' => 150, 'email' => 150, 'website' => 200,
                         'country' => 80, 'state' => 80, 'city' => 80, 'address' => 2000, 'description' => 5000];
    private const JOINS = 'FROM leads l JOIN lead_statuses s ON s.id = l.status_id
        LEFT JOIN lead_sources src ON src.id = l.source_id
        LEFT JOIN services sv ON sv.id = l.service_id
        LEFT JOIN users u ON u.id = l.assigned_to';

    public function __construct(private PDO $db, private Auth $auth) {}

    public function seesAll(): bool { return $this->auth->can('records.view_all'); }

    /** Dropdown data, always loaded from the database. */
    public function options(): array
    {
        return [
            'service_id'  => $this->db->query('SELECT id, name FROM services WHERE is_active = 1 AND deleted_at IS NULL ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR),
            'source_id'   => $this->db->query('SELECT id, name FROM lead_sources WHERE is_active = 1 ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR),
            'status_id'   => $this->db->query('SELECT id, name FROM lead_statuses ORDER BY sort_order, id')->fetchAll(PDO::FETCH_KEY_PAIR),
            'assigned_to' => $this->db->query("SELECT id, full_name FROM users WHERE status = 'active' AND deleted_at IS NULL ORDER BY full_name")->fetchAll(PDO::FETCH_KEY_PAIR),
            'priority'    => ['low' => 'Low', 'medium' => 'Medium', 'high' => 'High'],
        ];
    }

    /** WHERE clause + parameters from list filters; always includes the visibility rule. */
    private function where(array $f): array
    {
        $where = ['l.deleted_at IS NULL'];
        $args = [];
        if (!$this->seesAll()) { $where[] = 'l.assigned_to = ?'; $args[] = $this->auth->id(); }
        $get = fn(string $k) => is_string($f[$k] ?? null) ? trim($f[$k]) : '';

        foreach (['status_id', 'source_id', 'service_id', 'priority', 'assigned_to'] as $k) {
            $v = $get($k);
            if ($v === '') continue;
            if ($k === 'assigned_to' && $v === 'none') { $where[] = 'l.assigned_to IS NULL'; continue; }
            $where[] = "l.$k = ?";
            $args[] = $v;
        }
        foreach (['from' => ['>=', ' 00:00:00'], 'to' => ['<=', ' 23:59:59']] as $k => [$op, $time]) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $get($k))) { $where[] = "l.created_at $op ?"; $args[] = $get($k) . $time; }
        }
        if (($q = $get('q')) !== '') {
            $cols = ['l.lead_code', 'l.full_name', 'l.company_name', 'l.email', 'l.phone', 'l.city'];
            $where[] = '(' . implode(' OR ', array_map(fn($c) => "$c LIKE ?", $cols)) . ')';
            array_push($args, ...array_fill(0, count($cols), '%' . addcslashes($q, '%_\\') . '%'));
        }
        return [' WHERE ' . implode(' AND ', $where), $args];
    }

    public function count(array $filters): int
    {
        [$w, $a] = $this->where($filters);
        $s = $this->db->prepare('SELECT COUNT(*) ' . self::JOINS . $w);
        $s->execute($a);
        return (int) $s->fetchColumn();
    }

    public function search(array $filters, string $sort = 'id', string $dir = 'desc', int $limit = 25, int $offset = 0): array
    {
        // Whitelist: column names can never come directly from the request
        $columns = ['id' => 'l.id', 'name' => 'l.full_name', 'status' => 's.sort_order',
                    'priority' => 'l.priority', 'budget' => 'l.budget', 'assigned' => 'u.full_name', 'created' => 'l.created_at'];
        $order = ($columns[$sort] ?? 'l.id') . ($dir === 'asc' ? ' ASC' : ' DESC') . ', l.id DESC';
        [$w, $a] = $this->where($filters);
        $s = $this->db->prepare('SELECT l.*, s.name status_name, s.color status_color, src.name source_name,
            sv.name service_name, u.full_name assigned_name ' . self::JOINS . "$w ORDER BY $order LIMIT " . max(1, $limit) . ' OFFSET ' . max(0, $offset));
        $s->execute($a);
        return $s->fetchAll();
    }

    /** A single lead, or null if it does not exist or the user may not see it. */
    public function find(int $id): ?array
    {
        $sql = 'SELECT l.*, s.name status_name, s.color status_color, src.name source_name, sv.name service_name,
                u.full_name assigned_name ' . self::JOINS . ' WHERE l.id = ? AND l.deleted_at IS NULL';
        $args = [$id];
        if (!$this->seesAll()) { $sql .= ' AND l.assigned_to = ?'; $args[] = $this->auth->id(); }
        $s = $this->db->prepare($sql);
        $s->execute($args);
        return $s->fetch() ?: null;
    }

    private static function phone(string $v): string
    {
        return ltrim(preg_replace('/[\s\-().]/', '', $v), "'"); // apostrophe comes from re-importing a CSV export
    }

    /** @return array{0: array, 1: array} cleaned data and field => error */
    public function validate(array $input, ?array $existing = null): array
    {
        $opt = $this->options();
        $data = $errors = [];
        foreach (self::FIELDS as $field => $label) {
            $v = is_string($input[$field] ?? null) ? trim($input[$field]) : '';
            if (isset(self::MAX[$field]) && mb_strlen($v) > self::MAX[$field]) $errors[$field] = "$label is too long.";
            $data[$field] = $v === '' ? null : $v;
        }
        // Keep a value that was saved earlier even if that option has since been disabled
        foreach (['service_id', 'source_id', 'assigned_to'] as $k) {
            if ($data[$k] !== null && !isset($opt[$k][$data[$k]]) && (string) ($existing[$k] ?? '') !== $data[$k]) {
                $errors[$k] = 'Choose a valid ' . self::FIELDS[$k] . '.';
            }
        }
        if ($data['full_name'] === null) $errors['full_name'] = 'Full Name is required.';
        foreach (['phone', 'whatsapp'] as $k) {
            if ($data[$k] === null) continue;
            $data[$k] = self::phone($data[$k]);
            if (!preg_match('/^\+?\d{7,15}$/', $data[$k])) $errors[$k] = self::FIELDS[$k] . ' must have 7 to 15 digits.';
        }
        if ($data['phone'] === null) $errors['phone'] = 'Phone Number is required.';
        if ($data['email'] !== null && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Enter a valid email.';
        if ($data['website'] !== null) {
            if (!preg_match('#^https?://#i', $data['website'])) $data['website'] = 'https://' . $data['website'];
            if (!filter_var($data['website'], FILTER_VALIDATE_URL)) $errors['website'] = 'Enter a valid website.';
        }
        if ($data['budget'] !== null) {
            $b = str_replace(',', '', $data['budget']);
            if (!is_numeric($b) || $b < 0 || $b > 999999999999) $errors['budget'] = 'Budget must be a positive number.';
            else $data['budget'] = $b;
        }
        $data['priority'] = strtolower($data['priority'] ?? 'medium');
        if (!isset($opt['priority'][$data['priority']])) $errors['priority'] = 'Priority must be Low, Medium or High.';
        $data['status_id'] ??= (string) array_search('New', $opt['status_id'], true);
        if (!isset($opt['status_id'][$data['status_id']])) $errors['status_id'] = 'Choose a valid status.';

        // Users limited to their own records cannot hand leads to others
        if (!$this->seesAll()) $data['assigned_to'] = $existing ? $existing['assigned_to'] : $this->auth->id();

        if (!isset($errors['phone']) && !isset($errors['email'])) {
            // Only an OPEN lead blocks a duplicate; a closed (Won/Lost) contact may enquire again
            $sql = 'SELECT l.lead_code FROM leads l JOIN lead_statuses s ON s.id = l.status_id
                    WHERE l.deleted_at IS NULL AND s.is_won = 0 AND s.is_lost = 0 AND l.id <> ?
                    AND (l.phone = ?' . ($data['email'] ? ' OR l.email = ?' : '') . ') LIMIT 1';
            $s = $this->db->prepare($sql);
            $s->execute(array_merge([(int) ($existing['id'] ?? 0), $data['phone']], $data['email'] ? [$data['email']] : []));
            if ($code = $s->fetchColumn()) $errors['phone'] = "An open lead with this phone or email already exists ($code).";
        }
        return [$data, $errors];
    }

    /** Insert (id = null) or update a validated lead. */
    public function save(array $data, ?array $existing = null, string $via = 'created'): int
    {
        $cols = array_keys(self::FIELDS);
        $values = array_map(fn($c) => $data[$c], $cols);
        if (!$existing) {
            $this->db->prepare('INSERT INTO leads (' . implode(',', $cols) . ', created_by) VALUES (' . str_repeat('?,', count($cols)) . '?)')
                     ->execute([...$values, $this->auth->id()]);
            $id = (int) $this->db->lastInsertId();
            $code = sprintf('LD-%06d', $id);
            $this->db->prepare('UPDATE leads SET lead_code = ? WHERE id = ?')->execute([$code, $id]);
            $this->history($id, $via, "Lead $code $via");
            if ($via === 'created') (new NotificationService($this->db, $this->auth))->newLead($id, $code, (string) $data['full_name'], (int) $data['assigned_to']);
            $this->autoConvert($id);
            return $id;
        }
        $id = (int) $existing['id'];
        $this->db->prepare('UPDATE leads SET ' . implode(', ', array_map(fn($c) => "$c = ?", $cols)) . ' WHERE id = ?')
                 ->execute([...$values, $id]);
        $opt = $this->options();
        $changes = [];
        foreach ($cols as $c) {
            $old = $existing[$c]; $new = $data[$c];
            if ($c === 'budget' ? (float) $old === (float) $new && ($old === null) === ($new === null) : (string) $old === (string) $new) continue;
            $changes[] = in_array($c, ['status_id', 'assigned_to'], true)
                ? self::FIELDS[$c] . ': ' . ($opt[$c][$old] ?? 'none') . ' → ' . ($opt[$c][$new] ?? 'none')
                : self::FIELDS[$c] . ' changed';
        }
        if ($changes) $this->history($id, 'updated', "{$existing['lead_code']}: " . implode('; ', $changes));
        if ($data['assigned_to'] && (string) $existing['assigned_to'] !== (string) $data['assigned_to']) {
            (new NotificationService($this->db, $this->auth))->leadAssigned((int) $data['assigned_to'], $id, (string) $existing['lead_code'], (string) $data['full_name']);
        }
        if ((string) $existing['status_id'] !== (string) $data['status_id']) $this->autoConvert($id);
        return $id;
    }

    /** Assign many leads (null = unassign). "New" leads move to "Assigned". Returns number changed. */
    public function assign(array $ids, ?int $userId): int
    {
        if (!$this->seesAll()) return 0;
        $users = $this->options()['assigned_to'];
        if ($userId !== null && !isset($users[$userId])) return 0;
        $statuses = array_flip($this->options()['status_id']);
        $done = 0;
        foreach (array_unique(array_map('intval', $ids)) as $id) {
            $lead = $this->find($id);
            if (!$lead || (int) $lead['assigned_to'] === (int) $userId) continue;
            $status = $lead['status_id'];
            if ($userId !== null && $status == $statuses['New']) $status = $statuses['Assigned'];
            $this->db->prepare('UPDATE leads SET assigned_to = ?, status_id = ? WHERE id = ?')->execute([$userId, $status, $id]);
            $this->history($id, 'assigned', "{$lead['lead_code']} assigned to " . ($users[$userId] ?? 'nobody'));
            if ($userId) (new NotificationService($this->db, $this->auth))->leadAssigned($userId, $id, (string) $lead['lead_code'], (string) $lead['full_name']);
            $done++;
        }
        return $done;
    }

    public function delete(array $ids): int
    {
        $done = 0;
        foreach (array_unique(array_map('intval', $ids)) as $id) {
            if (!($lead = $this->find($id))) continue;
            $this->db->prepare('UPDATE leads SET deleted_at = NOW() WHERE id = ?')->execute([$id]);
            $this->history($id, 'deleted', "{$lead['lead_code']} deleted");
            $done++;
        }
        return $done;
    }

    public function changeStatus(array $lead, int $statusId): bool
    {
        $names = $this->options()['status_id'];
        if (!isset($names[$statusId]) || (int) $lead['status_id'] === $statusId) return false;
        $this->db->prepare('UPDATE leads SET status_id = ? WHERE id = ?')->execute([$statusId, $lead['id']]);
        $this->history((int) $lead['id'], 'status', "{$lead['lead_code']} status: {$lead['status_name']} → {$names[$statusId]}");
        $this->autoConvert((int) $lead['id']);
        return true;
    }

    /** Qualified and Won leads become customers automatically (never twice). */
    public function autoConvert(int $leadId): ?int
    {
        $s = $this->db->prepare("SELECT l.* FROM leads l JOIN lead_statuses s ON s.id = l.status_id
                                 WHERE l.id = ? AND l.deleted_at IS NULL AND (s.is_won = 1 OR s.name = 'Qualified')");
        $s->execute([$leadId]);
        if (!($lead = $s->fetch())) return null;
        $customers = new CustomerService($this->db, $this->auth);
        if ($existing = $customers->match($lead['phone'], $lead['email'], $leadId)) {
            if ($existing['deleted_at']) $customers->restore((int) $existing['id']);
            return (int) $existing['id'];
        }
        $id = $customers->create([
            'lead_id' => $leadId, 'full_name' => $lead['full_name'], 'company_name' => $lead['company_name'],
            'email' => $lead['email'], 'phone' => $lead['phone'], 'website' => $lead['website'], 'country' => $lead['country'],
            'state' => $lead['state'], 'city' => $lead['city'], 'address' => $lead['address'], 'assigned_to' => $lead['assigned_to'],
        ]);
        $this->history($leadId, 'converted', "{$lead['lead_code']} converted to customer");
        return $id;
    }

    public function history(int $leadId, string $type, string $text): void
    {
        $this->db->prepare('INSERT INTO lead_activities (lead_id, user_id, type, description) VALUES (?,?,?,?)')
                 ->execute([$leadId, $this->auth->id(), $type, $text]);
        log_activity($this->db, $this->auth->id(), 'lead_' . $type, $text);
    }

    public function activities(int $leadId): array
    {
        $s = $this->db->prepare('SELECT a.*, u.full_name FROM lead_activities a LEFT JOIN users u ON u.id = a.user_id WHERE a.lead_id = ? ORDER BY a.id DESC LIMIT 200');
        $s->execute([$leadId]);
        return $s->fetchAll();
    }
}

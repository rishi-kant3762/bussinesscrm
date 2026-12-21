<?php

/** Customer records: matching (no duplicates), validation and history. */
final class CustomerService
{
    public const FIELDS = [
        'full_name' => 'Full Name',
        'company_name' => 'Company Name',
        'phone' => 'Phone Number',
        'email' => 'Email',
        'website' => 'Website',
        'gst_number' => 'GST / Tax Number',
        'country' => 'Country',
        'state' => 'State',
        'city' => 'City',
        'address' => 'Address',
        'assigned_to' => 'Assigned Employee',
        'notes' => 'Customer Notes',
    ];
    private const MAX = [
        'full_name' => 100,
        'company_name' => 150,
        'email' => 150,
        'website' => 200,
        'gst_number' => 30,
        'country' => 80,
        'state' => 80,
        'city' => 80,
        'address' => 2000,
        'notes' => 5000
    ];

    public function __construct(private PDO $db, private Auth $auth) {}

    /** Existing customer for this lead / phone / email, including soft-deleted ones. */
    public function match(string $phone, ?string $email, int $leadId = 0): ?array
    {
        $s = $this->db->prepare('SELECT id, deleted_at FROM customers WHERE (lead_id = ? AND lead_id <> 0) OR phone = ? OR (email IS NOT NULL AND email = ?)
                                 ORDER BY (phone = ?) DESC LIMIT 1');
        $s->execute([$leadId, $phone, $email ?: null, $phone]);
        return $s->fetch() ?: null;
    }

    public function find(int $id): ?array
    {
        $s = $this->db->prepare('SELECT c.*, u.full_name assigned_name FROM customers c LEFT JOIN users u ON u.id = c.assigned_to
                                 WHERE c.id = ? AND c.deleted_at IS NULL' . own_sql($this->auth, 'c.assigned_to'));
        $s->execute([$id]);
        return $s->fetch() ?: null;
    }

    public function create(array $data): int
    {
        $cols = array_keys($data);
        $this->db->prepare('INSERT INTO customers (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')')
            ->execute(array_values($data));
        $id = (int) $this->db->lastInsertId();
        $this->log($id, 'customer_created', 'Customer added: ' . $data['full_name']);
        return $id;
    }

    public function update(int $id, array $data, string $what = 'Customer updated: '): void
    {
        $this->db->prepare('UPDATE customers SET ' . implode(', ', array_map(fn($c) => "$c = ?", array_keys($data))) . ' WHERE id = ?')
            ->execute([...array_values($data), $id]);
        $this->log($id, 'customer_updated', $what . ($data['full_name'] ?? ''));
    }

    public function restore(int $id): void
    {
        $this->db->prepare('UPDATE customers SET deleted_at = NULL WHERE id = ?')->execute([$id]);
        $this->log($id, 'customer_restored', 'Customer restored');
    }

    public function delete(int $id): bool
    {
        if (!($c = $this->find($id))) return false;
        $this->db->prepare('UPDATE customers SET deleted_at = NOW() WHERE id = ?')->execute([$id]);
        $this->log($id, 'customer_deleted', 'Customer deleted: ' . $c['full_name']);
        return true;
    }

    public function log(int $id, string $action, string $text): void
    {
        $this->db->prepare("INSERT INTO activity_logs (user_id, action, entity_type, entity_id, description, ip_address) VALUES (?,?,'customer',?,?,?)")
            ->execute([$this->auth->id(), $action, $id, mb_substr($text, 0, 255), $_SERVER['REMOTE_ADDR'] ?? null]);
    }

    /** @return array{0: array, 1: array, 2: ?int} data, errors, id of a deleted record to restore */
    public function validate(array $input, ?array $existing = null): array
    {
        $data = $errors = [];
        foreach (self::FIELDS as $field => $label) {
            $v = is_string($input[$field] ?? null) ? trim($input[$field]) : '';
            if (isset(self::MAX[$field]) && mb_strlen($v) > self::MAX[$field]) $errors[$field] = "$label is too long.";
            $data[$field] = $v === '' ? null : $v;
        }
        if ($data['full_name'] === null) $errors['full_name'] = 'Full Name is required.';
        $data['phone'] = preg_replace('/[\s\-().]/', '', (string) $data['phone']);
        if (!preg_match('/^\+?\d{7,15}$/', $data['phone'])) $errors['phone'] = 'Phone Number must have 7 to 15 digits.';
        if ($data['email'] !== null && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Enter a valid email.';
        if ($data['website'] !== null) {
            if (!preg_match('#^https?://#i', $data['website'])) $data['website'] = 'https://' . $data['website'];
            if (!filter_var($data['website'], FILTER_VALIDATE_URL)) $errors['website'] = 'Enter a valid website.';
        }
        if (!$this->auth->can('records.view_all')) {
            $data['assigned_to'] = $existing ? $existing['assigned_to'] : $this->auth->id();
        } elseif (
            $data['assigned_to'] !== null && !isset(active_users($this->db)[$data['assigned_to']])
            && (string) ($existing['assigned_to'] ?? '') !== $data['assigned_to']
        ) {
            $errors['assigned_to'] = 'Choose a valid employee.';
        }

        $restore = null;
        foreach (['phone', 'email'] as $k) {
            if (isset($errors[$k]) || $data[$k] === null) continue;
            $s = $this->db->prepare("SELECT id, deleted_at FROM customers WHERE $k = ? AND id <> ?");
            $s->execute([$data[$k], (int) ($existing['id'] ?? 0)]);
            if (!($other = $s->fetch())) continue;
            if ($other['deleted_at'] && !$existing && (!$restore || $restore === (int) $other['id'])) $restore = (int) $other['id'];
            else $errors[$k] = 'Another customer already uses this ' . $k . '.';
        }
        return [$data, $errors, $restore];
    }
}

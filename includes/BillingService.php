<?php

/** Quotations and invoices share one engine: items, totals, numbering, saving. */
final class BillingService
{
    public const TYPES = [
        'quotation' => [
            'table' => 'quotations',
            'items' => 'quotation_items',
            'fk' => 'quotation_id',
            'number' => 'quotation_number',
            'prefix' => 'QT-',
            'date' => 'quotation_date',
            'due' => 'valid_until',
            'dueLabel' => 'Valid until',
            'text' => 'terms',
            'textLabel' => 'Terms & Conditions',
            'status' => 'status',
            'perm' => 'quotations',
            'label' => 'Quotation',
            'dir' => 'quotations',
            'statuses' => ['draft' => 'Draft', 'sent' => 'Sent', 'accepted' => 'Accepted', 'rejected' => 'Rejected', 'expired' => 'Expired']
        ],
        'invoice'   => [
            'table' => 'invoices',
            'items' => 'invoice_items',
            'fk' => 'invoice_id',
            'number' => 'invoice_number',
            'prefix' => 'INV-',
            'date' => 'invoice_date',
            'due' => 'due_date',
            'dueLabel' => 'Due date',
            'text' => 'notes',
            'textLabel' => 'Notes',
            'status' => 'payment_status',
            'perm' => 'invoices',
            'label' => 'Invoice',
            'dir' => 'invoices',
            'statuses' => ['unpaid' => 'Unpaid', 'partial' => 'Partial', 'paid' => 'Paid', 'cancelled' => 'Cancelled']
        ],
    ];
    public array $c;

    public function __construct(private PDO $db, private Auth $auth, public string $type)
    {
        $this->c = self::TYPES[$type];
    }

    private function seesAll(): bool
    {
        return $this->auth->can('records.view_all');
    }

    /** Users who cannot see everything only see documents they created or for their own customers. */
    public function own(): string
    {
        $id = $this->auth->id();
        return $this->seesAll() ? '' : " AND (d.created_by = $id OR c.assigned_to = $id)";
    }

    private function base(): string
    {
        return "FROM {$this->c['table']} d JOIN customers c ON c.id = d.customer_id";
    }

    public function columns(): string
    {
        $paid = $this->type === 'invoice' ? ', (SELECT COALESCE(SUM(p.amount),0) FROM payments p WHERE p.invoice_id = d.id AND p.deleted_at IS NULL) paid' : '';
        return 'd.*, c.full_name customer_name, c.company_name customer_company, c.phone customer_phone, c.email customer_email,
                c.address customer_address, c.city customer_city, c.state customer_state, c.gst_number customer_gst' . $paid;
    }

    public function find(int $id): ?array
    {
        $s = $this->db->prepare('SELECT ' . $this->columns() . ' ' . $this->base() . ' WHERE d.id = ? AND d.deleted_at IS NULL' . $this->own());
        $s->execute([$id]);
        if (!($doc = $s->fetch())) return null;
        $i = $this->db->prepare("SELECT * FROM {$this->c['items']} WHERE {$this->c['fk']} = ? ORDER BY id");
        $i->execute([$id]);
        $doc['items'] = $i->fetchAll();
        return $doc;
    }

    /** [FROM … WHERE …, args] for list pages. */
    public function from(array $f): array
    {
        $w = ['d.deleted_at IS NULL'];
        $a = [];
        $g = fn(string $k) => is_string($f[$k] ?? null) ? trim($f[$k]) : '';
        if (($q = $g('q')) !== '') {
            $w[] = "(d.{$this->c['number']} LIKE ? OR c.full_name LIKE ? OR c.company_name LIKE ?)";
            array_push($a, ...array_fill(0, 3, like($q)));
        }
        $st = $g('status');
        if ($this->type === 'invoice' && $st === 'overdue') $w[] = "d.payment_status IN ('unpaid','partial') AND d.due_date < CURDATE()";
        elseif (isset($this->c['statuses'][$st])) {
            $w[] = "d.{$this->c['status']} = ?";
            $a[] = $st;
        }
        if (ctype_digit($g('customer_id')) && $g('customer_id') !== '') {
            $w[] = 'd.customer_id = ?';
            $a[] = $g('customer_id');
        }
        foreach (['from' => ['>=', 0], 'to' => ['<=', 0]] as $k => [$op]) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $g($k))) {
                $w[] = "d.{$this->c['date']} $op ?";
                $a[] = $g($k);
            }
        }
        return [$this->base() . ' WHERE ' . implode(' AND ', $w) . $this->own(), $a];
    }

    public function customers(?array $existing = null): array
    {
        $keep = (int) ($existing['customer_id'] ?? 0);
        return $this->db->query("SELECT id, CONCAT(full_name, IF(company_name IS NULL OR company_name = '', '', CONCAT(' (', company_name, ')')), ' · ', phone) FROM customers
                                 WHERE (deleted_at IS NULL" . own_sql($this->auth, 'assigned_to') . ") OR id = $keep ORDER BY full_name")->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    public function services(): array
    {
        return $this->db->query('SELECT id, name, price, tax_percent FROM services WHERE is_active = 1 AND deleted_at IS NULL ORDER BY name')->fetchAll();
    }

    public function deals(?array $existing = null): array
    {
        $keep = (int) ($existing['deal_id'] ?? 0);
        return $this->db->query('SELECT id, name FROM deals WHERE (deleted_at IS NULL' . own_sql($this->auth, 'assigned_to') . ") OR id = $keep ORDER BY id DESC")->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    /** Money maths in one place; every figure is recomputed on the server. */
    public static function calc(array $items): array
    {
        $t = ['subtotal' => 0.0, 'discount' => 0.0, 'tax' => 0.0, 'total' => 0.0];
        foreach ($items as &$it) {
            $gross = round($it['quantity'] * $it['price'], 2);
            $disc = min(round($it['discount'], 2), $gross);
            $tax = round(($gross - $disc) * $it['tax_percent'] / 100, 2);
            $it['line_total'] = round($gross - $disc + $tax, 2);
            $t['subtotal'] += $gross;
            $t['discount'] += $disc;
            $t['tax'] += $tax;
            $t['total'] += $it['line_total'];
        }
        unset($it);
        return ['items' => $items] + array_map(fn($v) => round($v, 2), $t);
    }

    /** @return array{0: array, 1: array, 2: array} data, items, errors */
    public function validate(array $in, ?array $existing = null, bool $locked = false): array
    {
        $g = fn(string $k) => is_string($in[$k] ?? null) ? trim($in[$k]) : '';
        $e = [];
        $d = [
            'customer_id' => $g('customer_id'),
            'date' => $g($this->c['date']),
            'due' => $g($this->c['due']),
            'text' => $g($this->c['text']),
            'status' => $g('status'),
            'deal_id' => $g('deal_id')
        ];
        $isDate = fn(string $v) => ($t = DateTime::createFromFormat('Y-m-d', $v)) && $t->format('Y-m-d') === $v;

        if ($locked && $existing) {            // an invoice that already has payments keeps its customer, date and items
            $d['customer_id'] = (string) $existing['customer_id'];
            $d['date'] = $existing[$this->c['date']];
            $items = array_map(fn($i) => [
                'service_id' => $i['service_id'],
                'description' => $i['description'],
                'quantity' => (float) $i['quantity'],
                'price' => (float) $i['price'],
                'discount' => (float) $i['discount'],
                'tax_percent' => (float) $i['tax_percent']
            ], $existing['items']);
        } else {
            if (!isset($this->customers($existing)[$d['customer_id']])) $e['customer_id'] = 'Choose a customer.';
            if (!$isDate($d['date'])) $e['date'] = 'Enter a valid date.';
            [$items, $itemError] = $this->parseItems($in['items'] ?? [], $existing);
            if ($itemError) $e['items'] = $itemError;
        }
        if ($d['due'] === '') {
            if ($this->type === 'invoice') $e['due'] = 'Due date is required.';
        } elseif (!$isDate($d['due'])) $e['due'] = 'Enter a valid date.';
        elseif (!isset($e['date']) && $d['due'] < $d['date']) $e['due'] = $this->c['dueLabel'] . ' cannot be before the date.';
        if (mb_strlen($d['text']) > 5000) $e['text'] = 'Too long (5000 characters maximum).';
        if ($this->type === 'quotation') {
            if (!isset($this->c['statuses'][$d['status']])) $d['status'] = $existing['status'] ?? 'draft';
            if ($d['deal_id'] !== '' && !isset($this->deals($existing)[$d['deal_id']])) $e['deal_id'] = 'Choose a valid deal.';
        }
        $calc = self::calc($items);
        if (!$items || isset($e['items'])) { /* message already set */
        } elseif ($calc['total'] <= 0) $e['items'] = 'The total must be greater than zero.';
        return [$d, $calc, $e];
    }

    private function parseItems($raw, ?array $existing): array
    {
        if (!is_array($raw) || !$raw) return [[], 'Add at least one item.'];
        if (count($raw) > 100) return [[], 'Maximum 100 items.'];
        $services = array_column($this->services(), null, 'id');
        $kept = array_column($existing['items'] ?? [], null, 'service_id');
        $items = [];
        foreach (array_values($raw) as $n => $r) {
            $r = is_array($r) ? $r : [];
            $v = fn(string $k) => is_string($r[$k] ?? null) ? trim(str_replace(',', '', $r[$k])) : '';
            $row = 'Item ' . ($n + 1) . ': ';
            if ($v('description') === '' || mb_strlen($v('description')) > 255) return [[], $row . 'description is required (max 255 characters).'];
            foreach (['quantity', 'price', 'tax_percent'] as $k) if (!is_numeric($v($k))) return [[], $row . "enter a number for $k."];
            if ($v('discount') !== '' && !is_numeric($v('discount'))) return [[], $row . 'discount must be a number.'];
            $it = [
                'service_id' => $v('service_id') !== '' ? (int) $v('service_id') : null,
                'description' => $v('description'),
                'quantity' => (float) $v('quantity'),
                'price' => (float) $v('price'),
                'discount' => (float) ($v('discount') ?: 0),
                'tax_percent' => (float) $v('tax_percent')
            ];
            if ($it['quantity'] <= 0 || $it['quantity'] > 1000000) return [[], $row . 'quantity must be more than 0.'];
            if ($it['price'] < 0 || $it['price'] > 1000000000) return [[], $row . 'price is not valid.'];
            if ($it['discount'] < 0 || $it['discount'] > round($it['quantity'] * $it['price'], 2)) return [[], $row . 'discount cannot be more than the item amount.'];
            if ($it['tax_percent'] < 0 || $it['tax_percent'] > 100) return [[], $row . 'tax must be between 0 and 100.'];
            if ($it['service_id'] !== null && !isset($services[$it['service_id']]) && !isset($kept[$it['service_id']])) $it['service_id'] = null;
            $items[] = $it;
        }
        return [$items, null];
    }

    /** Insert or update. $calc comes from validate()/calc(). Returns the id. */
    public function save(array $d, array $calc, ?array $existing, array $extra = []): int
    {
        $c = $this->c;
        $this->db->beginTransaction();
        try {
            $common = [
                'customer_id' => $d['customer_id'],
                $c['date'] => $d['date'],
                $c['due'] => $d['due'] ?: null,
                'subtotal' => $calc['subtotal'],
                'discount' => $calc['discount'],
                'tax' => $calc['tax'],
                'total' => $calc['total'],
                $c['text'] => $d['text'] ?: null
            ];
            if ($this->type === 'quotation') {
                $common['deal_id'] = ($d['deal_id'] ?? '') ?: null;
                $common['status'] = $d['status'];
            }
            if ($existing) {
                $id = (int) $existing['id'];
                $this->db->prepare("UPDATE {$c['table']} SET " . implode(', ', array_map(fn($k) => "$k = ?", array_keys($common))) . ' WHERE id = ?')
                    ->execute([...array_values($common), $id]);
                $this->db->prepare("DELETE FROM {$c['items']} WHERE {$c['fk']} = ?")->execute([$id]);
            } else {
                $row = [$c['number'] => 'TMP-' . bin2hex(random_bytes(8))] + $common + $extra + ['created_by' => $this->auth->id()];
                $this->db->prepare("INSERT INTO {$c['table']} (" . implode(',', array_keys($row)) . ') VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')')
                    ->execute(array_values($row));
                $id = (int) $this->db->lastInsertId();
                $this->db->prepare("UPDATE {$c['table']} SET {$c['number']} = ? WHERE id = ?")->execute([sprintf('%s%05d', $c['prefix'], $id), $id]);
            }
            $ins = $this->db->prepare("INSERT INTO {$c['items']} ({$c['fk']}, service_id, description, quantity, price, discount, tax_percent, line_total) VALUES (?,?,?,?,?,?,?,?)");
            foreach ($calc['items'] as $it) $ins->execute([$id, $it['service_id'], $it['description'], $it['quantity'], $it['price'], $it['discount'], $it['tax_percent'], $it['line_total']]);
            if ($this->type === 'invoice') $this->refreshStatus($id);
            $this->log($id, $this->type . '_saved', $c['label'] . ($existing ? ' updated' : ' created') . ': ' . ($existing[$c['number']] ?? sprintf('%s%05d', $c['prefix'], $id)));
            $this->db->commit();
            return $id;
        } catch (Throwable $t) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $t;
        }
    }

    /** Invoice payment status follows the payments recorded (cancelled stays cancelled). */
    public function refreshStatus(int $id): void
    {
        $s = $this->db->prepare('SELECT total, payment_status FROM invoices WHERE id = ? FOR UPDATE');
        $s->execute([$id]);
        if (!($inv = $s->fetch()) || $inv['payment_status'] === 'cancelled') return;
        $p = $this->db->prepare('SELECT COALESCE(SUM(amount),0) FROM payments WHERE invoice_id = ? AND deleted_at IS NULL');
        $p->execute([$id]);
        $paid = round((float) $p->fetchColumn(), 2);
        $status = $paid >= round((float) $inv['total'], 2) ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid');
        $this->db->prepare('UPDATE invoices SET payment_status = ? WHERE id = ?')->execute([$status, $id]);
    }

    public function setStatus(array $doc, string $status): ?string
    {
        if (!isset($this->c['statuses'][$status])) return 'Invalid status.';
        $id = (int) $doc['id'];
        if ($this->type === 'invoice') {
            if ($status !== 'cancelled' && $doc['payment_status'] !== 'cancelled') return 'Payment status follows the payments recorded.';
            if ($status === 'cancelled' && (float) $doc['paid'] > 0) return 'This invoice has payments. Delete them before cancelling.';
            $this->db->prepare('UPDATE invoices SET payment_status = ? WHERE id = ?')->execute([$status === 'cancelled' ? 'cancelled' : 'unpaid', $id]);
            if ($status !== 'cancelled') $this->refreshStatus($id);
        } else {
            $this->db->prepare('UPDATE quotations SET status = ? WHERE id = ?')->execute([$status, $id]);
        }
        $this->log($id, $this->type . '_status', "{$doc[$this->c['number']]} marked $status");
        return null;
    }

    public function delete(array $doc): ?string
    {
        if ($this->type === 'invoice' && (float) $doc['paid'] > 0) return 'This invoice has payments. Delete the payments first, or cancel is not possible either.';
        if ($this->type === 'quotation') {
            $s = $this->db->prepare('SELECT invoice_number FROM invoices WHERE quotation_id = ? AND deleted_at IS NULL LIMIT 1');
            $s->execute([$doc['id']]);
            if ($n = $s->fetchColumn()) return "An invoice ($n) was created from this quotation.";
        }
        $this->db->prepare("UPDATE {$this->c['table']} SET deleted_at = NOW() WHERE id = ?")->execute([$doc['id']]);
        $this->log((int) $doc['id'], $this->type . '_deleted', $this->c['label'] . ' deleted: ' . $doc[$this->c['number']]);
        return null;
    }

    /** Creates an invoice from a quotation (once). Returns the invoice id. */
    public function toInvoice(array $q): int
    {
        $inv = new self($this->db, $this->auth, 'invoice');
        $s = $this->db->prepare('SELECT id FROM invoices WHERE quotation_id = ? AND deleted_at IS NULL LIMIT 1');
        $s->execute([$q['id']]);
        if ($existing = $s->fetchColumn()) return (int) $existing;
        $items = array_map(fn($i) => [
            'service_id' => $i['service_id'],
            'description' => $i['description'],
            'quantity' => (float) $i['quantity'],
            'price' => (float) $i['price'],
            'discount' => (float) $i['discount'],
            'tax_percent' => (float) $i['tax_percent']
        ], $q['items']);
        $id = $inv->save(
            ['customer_id' => $q['customer_id'], 'date' => date('Y-m-d'), 'due' => date('Y-m-d', strtotime('+' . max(0, (int) setting($this->db, 'payment_terms_days', '15')) . ' days')), 'text' => (string) $q['terms']],
            self::calc($items),
            null,
            ['quotation_id' => $q['id']]
        );
        $this->db->prepare("UPDATE quotations SET status = 'accepted' WHERE id = ? AND status IN ('draft','sent')")->execute([$q['id']]);
        $this->log((int) $q['id'], 'quotation_converted', "{$q['quotation_number']} converted to an invoice");
        return $id;
    }

    public function log(int $id, string $action, string $text): void
    {
        $this->db->prepare('INSERT INTO activity_logs (user_id, action, entity_type, entity_id, description, ip_address) VALUES (?,?,?,?,?,?)')
            ->execute([$this->auth->id(), $action, $this->type, $id, mb_substr($text, 0, 255), $_SERVER['REMOTE_ADDR'] ?? null]);
    }

    /** Status shown to people: expired quotations / overdue invoices are worked out from the dates. */
    public function effectiveStatus(array $doc): string
    {
        $s = $doc[$this->c['status']];
        $due = $doc[$this->c['due']];
        if ($this->type === 'quotation' && in_array($s, ['draft', 'sent'], true) && $due && $due < date('Y-m-d')) return 'expired';
        return $s;
    }

    public function isOverdue(array $doc): bool
    {
        return $this->type === 'invoice' && in_array($doc['payment_status'], ['unpaid', 'partial'], true) && $doc['due_date'] < date('Y-m-d');
    }
}

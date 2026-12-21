<?php

/** Deals and the sales pipeline. */
final class DealService
{
    public const STAGES = ['qualification' => 'Qualification', 'proposal' => 'Proposal', 'negotiation' => 'Negotiation', 'won' => 'Won', 'lost' => 'Lost'];
    private const FROM = ' FROM deals d LEFT JOIN customers c ON c.id = d.customer_id LEFT JOIN leads l ON l.id = d.lead_id LEFT JOIN users u ON u.id = d.assigned_to';
    private const COLS = 'd.*, c.full_name customer_name, l.full_name lead_name, l.lead_code, u.full_name assigned_name';

    public function __construct(private PDO $db, private Auth $auth) {}

    private function seesAll(): bool
    {
        return $this->auth->can('records.view_all');
    }

    /** [FROM … WHERE …, args] */
    public function from(array $f): array
    {
        $w = ['d.deleted_at IS NULL'];
        $a = [];
        if (!$this->seesAll()) {
            $w[] = 'd.assigned_to = ?';
            $a[] = $this->auth->id();
        }
        $g = fn(string $k) => is_string($f[$k] ?? null) ? trim($f[$k]) : '';
        if (($q = $g('q')) !== '') {
            $w[] = '(d.name LIKE ? OR c.full_name LIKE ? OR l.full_name LIKE ?)';
            array_push($a, ...array_fill(0, 3, like($q)));
        }
        if ($this->seesAll() && ($e = $g('employee')) !== '') {
            $w[] = 'd.assigned_to = ?';
            $a[] = $e;
        }
        if (isset(self::STAGES[$g('stage')])) {
            $w[] = 'd.stage = ?';
            $a[] = $g('stage');
        }
        return [self::FROM . ' WHERE ' . implode(' AND ', $w), $a];
    }

    public function cols(): string
    {
        return self::COLS;
    }

    public function find(int $id): ?array
    {
        $s = $this->db->prepare('SELECT ' . self::COLS . self::FROM . ' WHERE d.id = ? AND d.deleted_at IS NULL' . own_sql($this->auth, 'd.assigned_to'));
        $s->execute([$id]);
        return $s->fetch() ?: null;
    }

    /** Pipeline: per stage up to $limit cards plus true counts/totals. */
    public function board(array $filters, int $limit = 50): array
    {
        [$from, $args] = $this->from($filters);
        $t = $this->db->prepare("SELECT d.stage, COUNT(*) n, COALESCE(SUM(d.value),0) total $from GROUP BY d.stage");
        $t->execute($args);
        $totals = array_column($t->fetchAll(), null, 'stage');
        $board = [];
        foreach (self::STAGES as $stage => $label) {
            $s = $this->db->prepare('SELECT ' . self::COLS . " $from AND d.stage = ? ORDER BY " . (in_array($stage, ['won', 'lost'], true) ? 'd.closed_at DESC' : 'd.expected_close_date IS NULL, d.expected_close_date') . ", d.id DESC LIMIT $limit");
            $s->execute([...$args, $stage]);
            $board[$stage] = ['label' => $label, 'deals' => $s->fetchAll(), 'count' => (int) ($totals[$stage]['n'] ?? 0), 'total' => (float) ($totals[$stage]['total'] ?? 0)];
        }
        return $board;
    }

    public function options(?array $existing = null): array
    {
        $keepC = (int) ($existing['customer_id'] ?? 0);
        $keepL = (int) ($existing['lead_id'] ?? 0);
        $own = own_sql($this->auth, 'assigned_to');
        return [
            'customer_id' => $this->db->query("SELECT id, CONCAT(full_name, ' · ', phone) FROM customers WHERE (deleted_at IS NULL$own) OR id = $keepC ORDER BY full_name")->fetchAll(PDO::FETCH_KEY_PAIR),
            'lead_id'     => $this->db->query("SELECT id, CONCAT(lead_code, ' · ', full_name) FROM leads WHERE (deleted_at IS NULL$own) OR id = $keepL ORDER BY id DESC")->fetchAll(PDO::FETCH_KEY_PAIR),
            'assigned_to' => active_users($this->db),
        ];
    }

    /** @return array{0: array, 1: array} */
    public function validate(array $in, ?array $existing = null): array
    {
        $opt = $this->options($existing);
        $g = fn(string $k) => is_string($in[$k] ?? null) ? trim($in[$k]) : '';
        $d = [
            'name' => $g('name'),
            'customer_id' => $g('customer_id'),
            'lead_id' => $g('lead_id'),
            'value' => str_replace(',', '', $g('value')),
            'expected_close_date' => $g('expected_close_date'),
            'stage' => $g('stage') ?: 'qualification',
            'assigned_to' => $g('assigned_to')
        ];
        $e = [];
        if ($d['name'] === '' || mb_strlen($d['name']) > 180) $e['name'] = 'Deal name is required (max 180 characters).';
        if (!is_numeric($d['value']) || $d['value'] < 0 || $d['value'] > 999999999999) $e['value'] = 'Enter the deal value (0 or more).';
        if ($d['expected_close_date'] !== '' && !(($t = DateTime::createFromFormat('Y-m-d', $d['expected_close_date'])) && $t->format('Y-m-d') === $d['expected_close_date'])) $e['expected_close_date'] = 'Invalid date.';
        if (!isset(self::STAGES[$d['stage']])) $e['stage'] = 'Choose a stage.';
        foreach (['customer_id', 'lead_id'] as $k) {
            if ($d[$k] !== '' && !isset($opt[$k][$d[$k]])) $e[$k] = 'Choose a valid ' . ($k === 'customer_id' ? 'customer' : 'lead') . '.';
        }
        if ($d['customer_id'] === '' && $d['lead_id'] === '' && !$e) $e['customer_id'] = 'Select a customer or a related lead.';
        if (!$this->seesAll()) $d['assigned_to'] = (string) ($existing['assigned_to'] ?? $this->auth->id());
        elseif ($d['assigned_to'] !== '' && !isset($opt['assigned_to'][$d['assigned_to']]) && $d['assigned_to'] !== (string) ($existing['assigned_to'] ?? '')) $e['assigned_to'] = 'Choose an employee.';
        return [$d, $e];
    }

    public function save(array $d, ?array $existing): int
    {
        $closing = in_array($d['stage'], ['won', 'lost'], true);
        $closedAt = !$closing ? null : (($existing && $existing['stage'] === $d['stage'] && $existing['closed_at']) ? $existing['closed_at'] : date('Y-m-d H:i:s'));
        $v = [$d['name'], $d['customer_id'] ?: null, $d['lead_id'] ?: null, $d['value'], $d['expected_close_date'] ?: null, $d['stage'], $d['assigned_to'] ?: null, $closedAt];
        $cols = 'name, customer_id, lead_id, value, expected_close_date, stage, assigned_to, closed_at';
        if ($existing) {
            $id = (int) $existing['id'];
            $this->db->prepare('UPDATE deals SET ' . str_replace(', ', ' = ?, ', $cols) . ' = ? WHERE id = ?')->execute([...$v, $id]);
        } else {
            $this->db->prepare("INSERT INTO deals ($cols) VALUES (?,?,?,?,?,?,?,?)")->execute($v);
            $id = (int) $this->db->lastInsertId();
        }
        $this->log($id, 'deal_saved', 'Deal ' . ($existing ? 'updated: ' : 'created: ') . $d['name']);
        if ($d['stage'] === 'won' && (!$existing || $existing['stage'] !== 'won')) $this->wonSideEffects($id, (int) $d['lead_id']);
        return $id;
    }

    public function move(array $deal, string $stage): bool
    {
        if (!isset(self::STAGES[$stage]) || $deal['stage'] === $stage) return false;
        $closing = in_array($stage, ['won', 'lost'], true);
        $this->db->prepare('UPDATE deals SET stage = ?, closed_at = ? WHERE id = ?')->execute([$stage, $closing ? date('Y-m-d H:i:s') : null, $deal['id']]);
        $this->log((int) $deal['id'], 'deal_stage', "Deal \"{$deal['name']}\": {$deal['stage']} → $stage");
        if ($stage === 'won') $this->wonSideEffects((int) $deal['id'], (int) $deal['lead_id']);
        return true;
    }

    /** A won deal marks its related lead Won (which also creates the customer, once). */
    private function wonSideEffects(int $dealId, int $leadId): void
    {
        $n = $this->db->prepare('SELECT name, value, assigned_to FROM deals WHERE id = ?');
        $n->execute([$dealId]);
        if ($deal = $n->fetch()) (new NotificationService($this->db, $this->auth))->dealWon($dealId, $deal['name'], (float) $deal['value'], (int) $deal['assigned_to'], setting($this->db, 'currency_symbol', '₹'));
        if (!$leadId) return;
        $ls = new LeadService($this->db, $this->auth);
        $lead = $ls->find($leadId);
        $won = array_search('Won', $ls->options()['status_id'], true);
        if ($lead && $won !== false) $ls->changeStatus($lead, (int) $won);
        if ($lead) $ls->autoConvert($leadId);   // no-op unless the lead is Won/Qualified; never duplicates
    }

    public function delete(int $id): bool
    {
        if (!($d = $this->find($id))) return false;
        $this->db->prepare('UPDATE deals SET deleted_at = NOW() WHERE id = ?')->execute([$id]);
        $this->log($id, 'deal_deleted', 'Deal deleted: ' . $d['name']);
        return true;
    }

    public function log(int $id, string $action, string $text): void
    {
        $this->db->prepare("INSERT INTO activity_logs (user_id, action, entity_type, entity_id, description, ip_address) VALUES (?,?,'deal',?,?,?)")
            ->execute([$this->auth->id(), $action, $id, mb_substr($text, 0, 255), $_SERVER['REMOTE_ADDR'] ?? null]);
    }
}

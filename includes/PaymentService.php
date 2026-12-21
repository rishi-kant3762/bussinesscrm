<?php
/** Recording, editing and removing payments against invoices. */
final class PaymentService
{
    public const METHODS = ['cash' => 'Cash', 'bank_transfer' => 'Bank transfer', 'upi' => 'UPI', 'card' => 'Card', 'cheque' => 'Cheque', 'online' => 'Online', 'other' => 'Other'];
    private BillingService $invoices;

    public function __construct(private PDO $db, private Auth $auth)
    {
        $this->invoices = new BillingService($db, $auth, 'invoice');
    }

    public function invoices(): BillingService { return $this->invoices; }

    public function from(array $f): array
    {
        $w = ['p.deleted_at IS NULL', 'i.deleted_at IS NULL']; $a = [];
        $g = fn(string $k) => is_string($f[$k] ?? null) ? trim($f[$k]) : '';
        if (($q = $g('q')) !== '') {
            $w[] = '(i.invoice_number LIKE ? OR c.full_name LIKE ? OR p.transaction_id LIKE ?)';
            array_push($a, ...array_fill(0, 3, like($q)));
        }
        if (isset(self::METHODS[$g('method')])) { $w[] = 'p.method = ?'; $a[] = $g('method'); }
        if (ctype_digit($g('invoice_id')) && $g('invoice_id') !== '') { $w[] = 'p.invoice_id = ?'; $a[] = $g('invoice_id'); }
        foreach (['from' => '>=', 'to' => '<='] as $k => $op) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $g($k))) { $w[] = "p.payment_date $op ?"; $a[] = $g($k); }
        }
        $own = str_replace('d.', 'i.', $this->invoices->own());
        return ['FROM payments p JOIN invoices i ON i.id = p.invoice_id JOIN customers c ON c.id = i.customer_id LEFT JOIN users u ON u.id = p.recorded_by WHERE ' . implode(' AND ', $w) . $own, $a];
    }

    public function find(int $id): ?array
    {
        $s = $this->db->prepare('SELECT p.* FROM payments p WHERE p.id = ? AND p.deleted_at IS NULL');
        $s->execute([$id]);
        $p = $s->fetch();
        return $p && $this->invoices->find((int) $p['invoice_id']) ? $p : null;     // visibility follows the invoice
    }

    /** Payable invoices for the picker (unpaid / partial). */
    public function openInvoices(int $keep = 0): array
    {
        $own = $this->invoices->own();
        return $this->db->query("SELECT d.id, d.invoice_number, c.full_name, d.total,
            d.total - (SELECT COALESCE(SUM(p.amount),0) FROM payments p WHERE p.invoice_id = d.id AND p.deleted_at IS NULL) AS pending
            FROM invoices d JOIN customers c ON c.id = d.customer_id WHERE d.deleted_at IS NULL
            AND (d.payment_status IN ('unpaid','partial') OR d.id = $keep)$own ORDER BY d.id DESC")->fetchAll();
    }

    /** @return array{0: array, 1: array} */
    public function validate(array $in): array
    {
        $g = fn(string $k) => is_string($in[$k] ?? null) ? trim($in[$k]) : '';
        $d = ['invoice_id' => $g('invoice_id'), 'amount' => str_replace(',', '', $g('amount')), 'method' => $g('method'), 'transaction_id' => $g('transaction_id'),
              'payment_date' => $g('payment_date'), 'notes' => $g('notes')];
        $e = [];
        if (!ctype_digit($d['invoice_id']) || $d['invoice_id'] === '') $e['invoice_id'] = 'Choose an invoice.';
        if (!is_numeric($d['amount']) || $d['amount'] <= 0 || $d['amount'] > 999999999999) $e['amount'] = 'Enter an amount greater than zero.';
        else $d['amount'] = round((float) $d['amount'], 2);
        if (!isset(self::METHODS[$d['method']])) $e['method'] = 'Choose a payment method.';
        if (!(($t = DateTime::createFromFormat('Y-m-d', $d['payment_date'])) && $t->format('Y-m-d') === $d['payment_date'])) $e['payment_date'] = 'Enter the payment date.';
        elseif ($d['payment_date'] > date('Y-m-d')) $e['payment_date'] = 'Payment date cannot be in the future.';
        if (mb_strlen($d['transaction_id']) > 100) $e['transaction_id'] = 'Too long.';
        if (mb_strlen($d['notes']) > 255) $e['notes'] = 'Too long (255 characters maximum).';
        return [$d, $e];
    }

    /** Insert ($existing = null) or update. Returns [paymentId|null, errors]. */
    public function save(array $d, ?array $existing): array
    {
        $this->db->beginTransaction();
        try {
            $lock = $this->db->prepare('SELECT id, total, payment_status, invoice_number, created_by FROM invoices WHERE id = ? AND deleted_at IS NULL FOR UPDATE');
            $lock->execute([$d['invoice_id']]);
            $inv = $lock->fetch();
            if (!$inv || !$this->invoices->find((int) $inv['id'])) { $this->db->rollBack(); return [null, ['invoice_id' => 'Invoice not found.']]; }
            if ($existing && (int) $existing['invoice_id'] !== (int) $inv['id']) { $this->db->rollBack(); return [null, ['invoice_id' => 'A payment cannot be moved to another invoice.']]; }
            if ($inv['payment_status'] === 'cancelled') { $this->db->rollBack(); return [null, ['invoice_id' => 'This invoice is cancelled.']]; }

            $paid = $this->db->prepare('SELECT COALESCE(SUM(amount),0) FROM payments WHERE invoice_id = ? AND deleted_at IS NULL AND id <> ?');
            $paid->execute([$inv['id'], (int) ($existing['id'] ?? 0)]);
            $pending = round((float) $inv['total'] - (float) $paid->fetchColumn(), 2);
            if ($d['amount'] > $pending) { $this->db->rollBack(); return [null, ['amount' => 'Amount is more than the pending ' . number_format($pending, 2) . '.']]; }

            $v = [$d['amount'], $d['method'], $d['transaction_id'] ?: null, $d['payment_date'], $d['notes'] ?: null];
            if ($existing) {
                $this->db->prepare('UPDATE payments SET amount = ?, method = ?, transaction_id = ?, payment_date = ?, notes = ? WHERE id = ?')->execute([...$v, $existing['id']]);
                $id = (int) $existing['id'];
            } else {
                $this->db->prepare('INSERT INTO payments (amount, method, transaction_id, payment_date, notes, invoice_id, recorded_by) VALUES (?,?,?,?,?,?,?)')
                         ->execute([...$v, $inv['id'], $this->auth->id()]);
                $id = (int) $this->db->lastInsertId();
            }
            $this->invoices->refreshStatus((int) $inv['id']);
            if (!$existing) (new NotificationService($this->db, $this->auth))->paymentReceived((int) $inv['id'], $inv['invoice_number'], $d['amount'], (int) $inv['created_by'], setting($this->db, 'currency_symbol', '₹'));
            $this->invoices->log((int) $inv['id'], 'payment_saved', 'Payment ' . number_format($d['amount'], 2) . ' ' . ($existing ? 'updated on ' : 'recorded for ') . $inv['invoice_number']);
            $this->db->commit();
            return [$id, []];
        } catch (PDOException $ex) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            if ($ex->getCode() === '23000') return [null, ['transaction_id' => 'This transaction ID is already recorded.']];
            throw $ex;
        }
    }

    public function delete(array $p): void
    {
        $this->db->beginTransaction();
        $this->db->prepare("UPDATE payments SET deleted_at = NOW(), transaction_id = NULL, notes = LEFT(CONCAT_WS(' | ', notes, IF(transaction_id IS NULL, NULL, CONCAT('Txn: ', transaction_id))), 255) WHERE id = ?")->execute([$p['id']]);
        $this->invoices->refreshStatus((int) $p['invoice_id']);
        $this->invoices->log((int) $p['invoice_id'], 'payment_deleted', 'Payment of ' . number_format((float) $p['amount'], 2) . ' deleted');
        $this->db->commit();
    }

    /** Invoiced / received / pending totals for the cards on the payments page. */
    public function summary(): array
    {
        $own = $this->invoices->own();
        $r = $this->db->query("SELECT COALESCE(SUM(d.total),0) invoiced,
              COALESCE(SUM((SELECT COALESCE(SUM(p.amount),0) FROM payments p WHERE p.invoice_id = d.id AND p.deleted_at IS NULL)),0) received,
              COALESCE(SUM(d.due_date < CURDATE()),0) overdue
            FROM invoices d JOIN customers c ON c.id = d.customer_id WHERE d.deleted_at IS NULL AND d.payment_status IN ('unpaid','partial','paid')$own")->fetch();
        return ['invoiced' => (float) $r['invoiced'], 'received' => (float) $r['received'], 'pending' => round((float) $r['invoiced'] - (float) $r['received'], 2)];
    }
}

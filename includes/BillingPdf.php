<?php
require_once ROOT . '/includes/fpdf/fpdf.php';

/** Builds the downloadable PDF for a quotation or an invoice. */
final class BillingPdf extends FPDF
{
    private array $widths = [10, 78, 16, 24, 22, 14, 26];      // adds up to 190 mm

    public static function enc(string $s): string
    {
        $s = str_replace(['₹', '€'], ['Rs.', 'EUR '], $s);
        return iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', $s) ?: '';
    }

    public static function build(array $doc, BillingService $svc, array $company, string $currency, array $payments = []): string
    {
        $cur = trim(self::enc($currency)) ?: '';
        $money = fn($v) => $cur . ' ' . number_format((float) $v, 2);
        $c = $svc->c;
        $pdf = new self('P', 'mm', 'A4');
        $pdf->SetAutoPageBreak(false);
        $pdf->SetTitle(self::enc($doc[$c['number']]));
        $pdf->AddPage();
        $t = fn(string $s) => self::enc($s);

        $logo = $company['logo'] ? ROOT . '/assets/uploads/' . $company['logo'] : '';
        if ($logo && is_file($logo)) {
            try {
                $pdf->Image($logo, 10, 10, 0, 14);
                $pdf->SetY(27);
            } catch (Throwable $e) { /* unsupported image: skip the logo */
            }
        }
        $pdf->SetFont('Helvetica', 'B', 16);
        $pdf->SetTextColor(37, 99, 235);
        $pdf->Cell(110, 8, $t($company['name']), 0, 0);
        $pdf->SetFont('Helvetica', 'B', 20);
        $pdf->Cell(80, 8, $t(strtoupper($c['label'])), 0, 1, 'R');
        $pdf->SetTextColor(70, 70, 70);
        $pdf->SetFont('Helvetica', '', 9);
        foreach (array_filter([$company['address'], $company['phone'], $company['email'], $company['website'], $company['gst'] ? 'GST: ' . $company['gst'] : '']) as $line) $pdf->MultiCell(110, 4.5, $t($line));
        $pdf->Ln(4);

        $top = $pdf->GetY();
        $pdf->SetFont('Helvetica', 'B', 9);
        $pdf->SetTextColor(120, 120, 120);
        $pdf->Cell(95, 5, 'BILL TO', 0, 1);
        $pdf->SetTextColor(20, 20, 20);
        $pdf->SetFont('Helvetica', 'B', 10);
        $pdf->Cell(95, 5, $t($doc['customer_name']), 0, 1);
        $pdf->SetFont('Helvetica', '', 9);
        $addr = implode(', ', array_filter([$doc['customer_address'], $doc['customer_city'], $doc['customer_state']]));
        foreach (array_filter([$doc['customer_company'], $addr, $doc['customer_phone'], $doc['customer_email'], $doc['customer_gst'] ? 'GST: ' . $doc['customer_gst'] : '']) as $line) $pdf->MultiCell(95, 4.5, $t($line));
        $bottom = $pdf->GetY();
        $pdf->SetXY(120, $top);
        $meta = [$c['label'] . ' No.' => $doc[$c['number']], 'Date' => date('d M Y', strtotime($doc[$c['date']]))];
        if ($doc[$c['due']]) $meta[$c['dueLabel']] = date('d M Y', strtotime($doc[$c['due']]));
        $meta['Status'] = $c['statuses'][$svc->effectiveStatus($doc)] ?? '';
        foreach ($meta as $k => $v) {
            $pdf->SetX(120);
            $pdf->SetFont('Helvetica', '', 9);
            $pdf->SetTextColor(120, 120, 120);
            $pdf->Cell(30, 5, $t($k));
            $pdf->SetFont('Helvetica', 'B', 9);
            $pdf->SetTextColor(20, 20, 20);
            $pdf->Cell(40, 5, $t($v), 0, 1, 'R');
        }
        $pdf->SetY(max($bottom, $pdf->GetY()) + 6);

        $pdf->tableHeader();
        foreach ($doc['items'] as $n => $it) {
            $cells = [
                (string) ($n + 1),
                $t($it['description']),
                rtrim(rtrim(number_format((float) $it['quantity'], 2), '0'), '.'),
                number_format((float) $it['price'], 2),
                number_format((float) $it['discount'], 2),
                rtrim(rtrim(number_format((float) $it['tax_percent'], 2), '0'), '.') . '%',
                number_format((float) $it['line_total'], 2)
            ];
            $h = max(1, $pdf->lines($pdf->widths[1], $cells[1])) * 5 + 2;
            if ($pdf->GetY() + $h > 262) {
                $pdf->AddPage();
                $pdf->tableHeader();
            }
            $y = $pdf->GetY();
            $x = 10;
            $pdf->SetFont('Helvetica', '', 9);
            $pdf->SetTextColor(20, 20, 20);
            foreach ($cells as $i => $txt) {
                $pdf->SetXY($x, $y);
                if ($i === 1) $pdf->MultiCell($pdf->widths[1], 5, $txt, 0, 'L');
                else $pdf->Cell($pdf->widths[$i], 5, $txt, 0, 0, $i === 0 ? 'C' : 'R');
                $x += $pdf->widths[$i];
            }
            $pdf->SetDrawColor(225, 225, 225);
            $pdf->Line(10, $y + $h - 1, 200, $y + $h - 1);
            $pdf->SetY($y + $h);
        }
        if ($pdf->GetY() > 225) $pdf->AddPage();
        $pdf->Ln(3);
        $totals = ['Subtotal' => $doc['subtotal'], 'Discount' => -(float) $doc['discount'], 'Tax' => $doc['tax']];
        foreach ($totals as $k => $v) {
            $pdf->SetX(130);
            $pdf->SetFont('Helvetica', '', 9);
            $pdf->Cell(35, 6, $k);
            $pdf->Cell(35, 6, $t(($v < 0 ? '-' : '') . $money(abs((float) $v))), 0, 1, 'R');
        }
        $pdf->SetX(130);
        $pdf->SetFont('Helvetica', 'B', 11);
        $pdf->SetFillColor(234, 241, 255);
        $pdf->Cell(35, 8, 'Total', 0, 0, 'L', true);
        $pdf->Cell(35, 8, $t($money($doc['total'])), 0, 1, 'R', true);
        if ($svc->type === 'invoice') {
            $pdf->SetFont('Helvetica', '', 9);
            $pdf->SetX(130);
            $pdf->Cell(35, 6, 'Paid');
            $pdf->Cell(35, 6, $t($money($doc['paid'])), 0, 1, 'R');
            $pdf->SetX(130);
            $pdf->SetFont('Helvetica', 'B', 9);
            $pdf->Cell(35, 6, 'Balance due');
            $pdf->Cell(35, 6, $t($money(max(0, $doc['total'] - $doc['paid']))), 0, 1, 'R');
        }
        if (trim((string) $doc[$c['text']]) !== '') {
            $pdf->Ln(6);
            if ($pdf->GetY() > 250) $pdf->AddPage();
            $pdf->SetFont('Helvetica', 'B', 9);
            $pdf->Cell(0, 5, $t($c['textLabel']), 0, 1);
            $pdf->SetFont('Helvetica', '', 9);
            $pdf->SetTextColor(70, 70, 70);
            $pdf->MultiCell(190, 4.5, $t($doc[$c['text']]));
        }
        return $pdf->Output('S');
    }

    public function tableHeader(): void
    {
        $this->SetFont('Helvetica', 'B', 8);
        $this->SetFillColor(245, 247, 250);
        $this->SetTextColor(100, 100, 100);
        foreach (['#', 'Description', 'Qty', 'Price', 'Discount', 'Tax', 'Amount'] as $i => $h) $this->Cell($this->widths[$i], 7, $h, 0, 0, $i === 1 ? 'L' : ($i === 0 ? 'C' : 'R'), true);
        $this->Ln(8);
    }

    public function __get($n)
    {
        return $n === 'widths' ? $this->widths : null;
    }

    /** Number of lines a text needs inside a cell of width $w (standard FPDF word-wrap count). */
    public function lines(float $w, string $txt): int
    {
        $this->SetFont('Helvetica', '', 9);
        $n = 0;
        foreach (explode("\n", $txt) as $para) {
            $line = '';
            $n++;
            foreach (preg_split('/(?<=\s)/', $para) as $word) {
                if ($this->GetStringWidth($line . $word) > $w - 2 && $line !== '') {
                    $n++;
                    $line = '';
                }
                while ($this->GetStringWidth($word) > $w - 2 && strlen($word) > 1) {
                    $word = substr($word, (int) (($w - 2) / 2));
                    $n++;
                }
                $line .= $word;
            }
        }
        return $n;
    }
}

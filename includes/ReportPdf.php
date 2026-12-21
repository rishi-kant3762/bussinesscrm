<?php
require_once ROOT . '/includes/BillingPdf.php';

/** Landscape table PDF for any report. */
final class ReportPdf extends FPDF
{
    public string $footerText = '';

    public function Footer(): void
    {
        $this->SetY(-10); $this->SetFont('Helvetica', '', 8); $this->SetTextColor(130, 130, 130);
        $this->Cell(0, 5, $this->footerText . '   Page ' . $this->PageNo() . '/{nb}', 0, 0, 'C');
    }

    private function fit(string $s, float $w): string
    {
        if ($this->GetStringWidth($s) <= $w - 2) return $s;
        while ($s !== '' && $this->GetStringWidth($s . '...') > $w - 2) $s = substr($s, 0, -1);
        return $s . '...';
    }

    public static function build(array $report, string $company, string $period, string $currency): string
    {
        $pdf = new self('L', 'mm', 'A4');
        $pdf->AliasNbPages();
        $pdf->SetAutoPageBreak(false);
        $enc = fn(string $s) => BillingPdf::enc($s);
        $pdf->footerText = $enc($company . ' - ' . $report['title']);
        $cols = $report['columns'];
        $weights = array_map(fn($c) => $c[1] === 'text' ? 3.0 : ($c[1] === 'money' ? 2.0 : 1.5), $cols);
        $widths = array_map(fn($w) => 277 * $w / array_sum($weights), $weights);

        $header = function () use ($pdf, $cols, $widths, $enc) {
            $pdf->SetFont('Helvetica', 'B', 8); $pdf->SetFillColor(234, 241, 255); $pdf->SetTextColor(60, 60, 60);
            foreach ($cols as $i => [$label, $type]) $pdf->Cell($widths[$i], 7, $pdf->fit($enc($label), $widths[$i]), 0, 0, $type === 'text' ? 'L' : 'R', true);
            $pdf->Ln(8);
        };
        $pdf->AddPage();
        $pdf->SetFont('Helvetica', 'B', 15); $pdf->SetTextColor(37, 99, 235); $pdf->Cell(0, 8, $enc($report['title']), 0, 1);
        $pdf->SetFont('Helvetica', '', 9); $pdf->SetTextColor(90, 90, 90);
        $pdf->Cell(0, 5, $enc($company . '   |   ' . $period . '   |   Amounts in ' . (trim(BillingPdf::enc($currency)) ?: '')), 0, 1);
        $pdf->Ln(3);
        $header();
        $all = $report['rows'];
        if ($report['totals']) $all[] = $report['totals'];
        foreach ($all as $n => $row) {
            $isTotal = $report['totals'] && $n === count($all) - 1;
            if ($pdf->GetY() > 190) { $pdf->AddPage(); $header(); }
            $pdf->SetFont('Helvetica', $isTotal ? 'B' : '', 8); $pdf->SetTextColor(20, 20, 20);
            if ($isTotal) $pdf->SetFillColor(245, 247, 250);
            foreach ($cols as $i => [, $type]) {
                $txt = $enc(ReportService::format($row[$i], $type));
                $pdf->Cell($widths[$i], 6, $pdf->fit($txt, $widths[$i]), 0, 0, $type === 'text' ? 'L' : 'R', $isTotal);
            }
            $pdf->Ln();
            if (!$isTotal) { $pdf->SetDrawColor(235, 235, 235); $pdf->Line(10, $pdf->GetY(), 287, $pdf->GetY()); }
        }
        if (!$report['rows']) { $pdf->Ln(4); $pdf->SetFont('Helvetica', 'I', 9); $pdf->Cell(0, 6, 'No data for this period.'); }
        return $pdf->Output('S');
    }
}

<?php
/** Minimal CSV / XLSX reader and writer (no external libraries). */
final class Spreadsheet
{
    /** @return array<int, string[]> rows, including the header row */
    public static function read(string $path, string $ext, int $maxRows = 1001): array
    {
        return $ext === 'xlsx' ? self::readXlsx($path, $maxRows) : self::readCsv($path, $maxRows);
    }

    private static function readCsv(string $path, int $max): array
    {
        $text = (string) file_get_contents($path);
        if (str_contains($text, "\0")) throw new RuntimeException('This is not a valid CSV file.');
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
        if (!mb_check_encoding($text, 'UTF-8')) $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        $h = fopen('php://temp', 'r+');
        fwrite($h, $text);
        rewind($h);
        $rows = [];
        while (count($rows) <= $max && ($r = fgetcsv($h, null, ',', '"', '')) !== false) {
            $r = array_map(fn($v) => trim((string) $v), $r);
            if (implode('', $r) !== '') $rows[] = $r;
        }
        return $rows;
    }

    private static function xml(ZipArchive $zip, string $name): ?SimpleXMLElement
    {
        $stat = $zip->statName($name);
        if (!$stat) return null;
        if ($stat['size'] > 20 * 1024 * 1024) throw new RuntimeException('The Excel file is too large.');
        $xml = simplexml_load_string((string) $zip->getFromName($name), SimpleXMLElement::class, LIBXML_NONET);
        return $xml ?: null;
    }

    private static function readXlsx(string $path, int $max): array
    {
        if (!class_exists('ZipArchive')) throw new RuntimeException('Enable the PHP zip extension for Excel files, or upload CSV.');
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) throw new RuntimeException('This is not a valid .xlsx file.');
        $shared = [];
        if ($s = self::xml($zip, 'xl/sharedStrings.xml')) {
            foreach ($s->si as $si) {
                $t = isset($si->t) ? (string) $si->t : '';
                foreach ($si->r as $run) $t .= (string) $run->t;
                $shared[] = $t;
            }
        }
        $sheet = self::xml($zip, 'xl/worksheets/sheet1.xml');
        $zip->close();
        if (!$sheet) throw new RuntimeException('No worksheet found in the file.');
        $rows = [];
        foreach ($sheet->sheetData->row as $row) {
            $cells = [];
            $next = 0;
            foreach ($row->c as $c) {
                if (preg_match('/^[A-Z]+/', (string) $c['r'], $m)) {       // empty cells are skipped in the file
                    $col = 0;
                    foreach (str_split($m[0]) as $ch) $col = $col * 26 + ord($ch) - 64;
                    $next = $col - 1;
                }
                if ($next > 100) break;
                $v = match ((string) $c['t']) {
                    's'         => $shared[(int) $c->v] ?? '',
                    'inlineStr' => (string) $c->is->t,
                    default     => (string) $c->v,
                };
                if ((string) $c['t'] === '' && stripos($v, 'E+') !== false) $v = sprintf('%.0f', (float) $v);
                $cells[$next++] = trim($v);
            }
            if (implode('', $cells) === '') continue;
            $full = array_fill(0, max(array_keys($cells)) + 1, '');
            $rows[] = array_replace($full, $cells);
            if (count($rows) > $max) break;
        }
        return $rows;
    }

    public static function downloadCsv(string $name, array $rows): never
    {
        header('Content-Type: text/csv; charset=utf-8');
        header("Content-Disposition: attachment; filename=\"$name.csv\"");
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        foreach ($rows as $r) {
            // Block spreadsheet formula injection
            fputcsv($out, array_map(fn($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : $v, $r), ',', '"', '');
        }
        exit;
    }

    public static function downloadXlsx(string $name, array $rows): never
    {
        $ns = 'http://schemas.openxmlformats.org';
        $data = '';
        foreach ($rows as $r) {
            $data .= '<row>';
            foreach ($r as $v) {       // inline strings are never evaluated as formulas
                if (is_int($v) || is_float($v)) { $data .= '<c><v>' . (is_int($v) ? $v : rtrim(rtrim(sprintf('%.4F', $v), '0'), '.')) . '</v></c>'; continue; }
                $clean = preg_replace('/[^\x09\x0A\x0D\x20-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string) $v);
                $data .= '<c t="inlineStr"><is><t xml:space="preserve">' . htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</t></is></c>';
            }
            $data .= '</row>';
        }
        $files = [
            '[Content_Types].xml' => "<Types xmlns=\"$ns/package/2006/content-types\"><Default Extension=\"rels\" ContentType=\"application/vnd.openxmlformats-package.relationships+xml\"/><Default Extension=\"xml\" ContentType=\"application/xml\"/><Override PartName=\"/xl/workbook.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml\"/><Override PartName=\"/xl/worksheets/sheet1.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/></Types>",
            '_rels/.rels' => "<Relationships xmlns=\"$ns/package/2006/relationships\"><Relationship Id=\"rId1\" Type=\"$ns/officeDocument/2006/relationships/officeDocument\" Target=\"xl/workbook.xml\"/></Relationships>",
            'xl/workbook.xml' => "<workbook xmlns=\"$ns/spreadsheetml/2006/main\" xmlns:r=\"$ns/officeDocument/2006/relationships\"><sheets><sheet name=\"Data\" sheetId=\"1\" r:id=\"rId1\"/></sheets></workbook>",
            'xl/_rels/workbook.xml.rels' => "<Relationships xmlns=\"$ns/package/2006/relationships\"><Relationship Id=\"rId1\" Type=\"$ns/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet1.xml\"/></Relationships>",
            'xl/worksheets/sheet1.xml' => "<worksheet xmlns=\"$ns/spreadsheetml/2006/main\"><sheetData>$data</sheetData></worksheet>",
        ];
        $tmp = tempnam(sys_get_temp_dir(), 'x');
        $zip = new ZipArchive();
        $zip->open($tmp, ZipArchive::OVERWRITE);
        foreach ($files as $path => $xml) $zip->addFromString($path, '<?xml version="1.0" encoding="UTF-8"?>' . $xml);
        $zip->close();
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header("Content-Disposition: attachment; filename=\"$name.xlsx\"");
        header('Content-Length: ' . filesize($tmp));
        readfile($tmp);
        unlink($tmp);
        exit;
    }
}

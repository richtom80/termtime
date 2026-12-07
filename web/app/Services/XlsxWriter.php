<?php

namespace App\Services;

use ZipArchive;

/**
 * A minimal one-sheet .xlsx writer (no dependency; needs ext-zip).
 *
 * Text goes in as inline strings, so a project called "=HYPERLINK(...)" stays text in Excel.
 * Only the totals row carries a formula, and that one is ours.
 */
class XlsxWriter
{
    /**
     * @param  list<string>  $headers
     * @param  list<list<string|int|float|null>>  $rows  numbers become numeric cells, everything else text
     * @param  list<int>  $sumColumns  zero-based columns to total in a last row
     * @return string the .xlsx file bytes
     */
    public static function build(string $sheetName, array $headers, array $rows, array $sumColumns = [], array $widths = []): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            .'<cols>'.implode('', array_map(fn ($w, $i) => '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.$w.'" customWidth="1"/>', $widths ?: array_fill(0, count($headers), 16), array_keys($widths ?: $headers))).'</cols>'
            .'<sheetData>';

        $xml .= '<row r="1">'.implode('', array_map(fn ($h, $c) => self::text($c, 1, $h, 1), $headers, array_keys($headers))).'</row>';

        $n = 1;
        foreach ($rows as $row) {
            $n++;
            $xml .= '<row r="'.$n.'">';
            foreach (array_values($row) as $c => $v) {
                $xml .= is_int($v) || is_float($v)
                    ? '<c r="'.self::col($c).$n.'" s="2"><v>'.$v.'</v></c>'
                    : self::text($c, $n, (string) $v, 0);
            }
            $xml .= '</row>';
        }

        if ($sumColumns && $rows) {
            $t = $n + 1;
            $xml .= '<row r="'.$t.'">'.self::text(0, $t, 'Total', 1);
            foreach ($sumColumns as $c) {
                $L = self::col($c);
                $xml .= '<c r="'.$L.$t.'" s="3"><f>SUM('.$L.'2:'.$L.$n.')</f></c>';
            }
            $xml .= '</row>';
        }

        $last = self::col(max(0, count($headers) - 1));
        $xml .= '</sheetData>'.($rows ? '<autoFilter ref="A1:'.$last.($n).'"/>' : '').'</worksheet>';

        $name = htmlspecialchars(mb_substr(preg_replace('/[\\\\\/?*\[\]:]/', ' ', $sheetName), 0, 31), ENT_XML1);
        $parts = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="'.$name.'" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
            // 0 plain, 1 bold, 2 number 0.00, 3 bold number 0.00
            'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="4"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/><xf numFmtId="2" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="2" fontId="1" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>',
            'xl/worksheets/sheet1.xml' => $xml,
        ];

        $file = tempnam(sys_get_temp_dir(), 'tt');
        $zip = new ZipArchive;
        $zip->open($file, ZipArchive::OVERWRITE | ZipArchive::CREATE);
        foreach ($parts as $path => $body) {
            $zip->addFromString($path, $body);
        }
        $zip->close();
        $bytes = file_get_contents($file);
        unlink($file);

        return $bytes;
    }

    private static function text(int $c, int $r, string $v, int $style): string
    {
        // Strip characters XML 1.0 forbids, then escape.
        $v = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $v) ?? '';

        return '<c r="'.self::col($c).$r.'" t="inlineStr"'.($style ? ' s="'.$style.'"' : '').'><is><t xml:space="preserve">'.htmlspecialchars($v, ENT_XML1 | ENT_QUOTES).'</t></is></c>';
    }

    private static function col(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26).$s;
        }

        return $s;
    }
}

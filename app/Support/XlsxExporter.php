<?php

namespace App\Support;

class XlsxExporter
{
    public static function generate(string $title, array $columns, iterable $rows, array $summary = []): string
    {
        $rowData = is_array($rows) ? $rows : iterator_to_array($rows, false);
        $sheetRows = [];
        $widths = array_map(fn ($col) => max(14, mb_strlen((string) $col) + 4), $columns);

        $sheetRows[] = self::buildTextRow(1, [$title], 1);
        $sheetRows[] = self::buildTextRow(2, ['Diekspor: '.now()->format('d/m/Y H:i').' · CV Paperbag Abadi'], 0);
        $rowIdx = 3;

        if ($summary !== []) {
            foreach ($summary as $label => $value) {
                $sheetRows[] = self::buildTextRow($rowIdx++, [$label, (string) $value], 2);
            }
            $rowIdx++;
        }

        $headerCells = '';
        foreach (array_values($columns) as $cIdx => $col) {
            $ref = self::colLetter($cIdx + 1).$rowIdx;
            $headerCells .= '<c r="'.$ref.'" t="inlineStr" s="1"><is><t>'.self::xml((string) $col).'</t></is></c>';
        }
        $sheetRows[] = '<row r="'.$rowIdx.'">'.$headerCells.'</row>';
        $rowIdx++;

        foreach ($rowData as $row) {
            $cells = '';
            foreach (array_values($row) as $cIdx => $val) {
                $widths[$cIdx] = min(48, max($widths[$cIdx] ?? 14, mb_strlen((string) $val) + 3));
                $ref = self::colLetter($cIdx + 1).$rowIdx;
                if (is_int($val) || is_float($val)) {
                    $cells .= '<c r="'.$ref.'" s="0"><v>'.$val.'</v></c>';
                } else {
                    $text = (string) $val;
                    if (preg_match('/^[=+@\-]/', $text)) {
                        $text = "'".$text;
                    }
                    $cells .= '<c r="'.$ref.'" t="inlineStr" s="0"><is><t>'.self::xml($text).'</t></is></c>';
                }
            }
            $sheetRows[] = '<row r="'.$rowIdx.'">'.$cells.'</row>';
            $rowIdx++;
        }

        $colsXml = '<cols>';
        foreach ($widths as $i => $w) {
            $n = $i + 1;
            $colsXml .= '<col min="'.$n.'" max="'.$n.'" width="'.$w.'" customWidth="1"/>';
        }
        $colsXml .= '</cols>';

        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .$colsXml
            .'<sheetData>'.implode('', $sheetRows).'</sheetData>'
            .'</worksheet>';

        $stylesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2">'
            .'<font><sz val="11"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="3">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF182A42"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="3">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            .'<xf numFmtId="0" fontId="0" fillId="1" borderId="0" xfId="0" applyFill="1"/>'
            .'</cellXfs>'
            .'</styleSheet>';

        $workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="Laporan" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>';

        $relsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';

        $wbRelsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';

        $contentTypesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>';

        $files = [
            '[Content_Types].xml' => $contentTypesXml,
            '_rels/.rels' => $relsXml,
            'xl/workbook.xml' => $workbookXml,
            'xl/_rels/workbook.xml.rels' => $wbRelsXml,
            'xl/styles.xml' => $stylesXml,
            'xl/worksheets/sheet1.xml' => $sheetXml,
        ];

        if (class_exists(\ZipArchive::class)) {
            $tmp = tempnam(sys_get_temp_dir(), 'iscp_xlsx_');
            $zip = new \ZipArchive;
            if ($zip->open($tmp, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true) {
                foreach ($files as $name => $content) {
                    $zip->addFromString($name, $content);
                }
                $zip->close();
                $bytes = file_get_contents($tmp);
                @unlink($tmp);

                return $bytes ?: self::buildZip($files);
            }
            @unlink($tmp);
        }

        return self::buildZip($files);
    }

    private static function buildTextRow(int $rowIdx, array $values, int $style): string
    {
        $cells = '';
        foreach (array_values($values) as $cIdx => $text) {
            $ref = self::colLetter($cIdx + 1).$rowIdx;
            $cells .= '<c r="'.$ref.'" t="inlineStr" s="'.$style.'"><is><t>'.self::xml((string) $text).'</t></is></c>';
        }

        return '<row r="'.$rowIdx.'">'.$cells.'</row>';
    }

    private static function colLetter(int $index): string
    {
        $letter = '';
        while ($index > 0) {
            $mod = ($index - 1) % 26;
            $letter = chr(65 + $mod).$letter;
            $index = intdiv($index - 1, 26);
        }

        return $letter;
    }

    private static function xml(string $text): string
    {
        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function buildZip(array $files): string
    {
        $data = '';
        $central = '';
        $offset = 0;

        foreach ($files as $name => $content) {
            $crc = crc32($content) & 0xFFFFFFFF;
            $uncompLen = strlen($content);
            $compressed = function_exists('gzdeflate') ? gzdeflate($content, 6) : $content;
            $method = function_exists('gzdeflate') && $compressed !== false ? 8 : 0;
            if ($compressed === false) {
                $compressed = $content;
            }
            $compLen = strlen($compressed);
            $nameLen = strlen($name);

            $localHeader = pack('VvvvvvVVVvv',
                0x04034B50, 20, 0x0800, $method, 0, 0, $crc, $compLen, $uncompLen, $nameLen, 0
            ).$name;

            $centralHeader = pack('VvvvvvvVVVvvvvvVV',
                0x02014B50, 20, 20, 0x0800, $method, 0, 0, $crc, $compLen, $uncompLen, $nameLen, 0, 0, 0, 0, 0, $offset
            ).$name;

            $data .= $localHeader.$compressed;
            $central .= $centralHeader;
            $offset += strlen($localHeader) + $compLen;
        }

        $count = count($files);
        $eocd = pack('VvvvvVVv', 0x06054B50, 0, 0, $count, $count, strlen($central), $offset, 0);

        return $data.$central.$eocd;
    }
}

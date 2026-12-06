<?php

namespace App\Services;

/** Minimal OOXML workbook. All user-entered text is stored as inline strings, never formulas. */
final class ReportWorkbook
{
    private static function xml(string $text): string
    {
        $clean = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text);
        if ($clean === null) throw new \InvalidArgumentException('Invalid UTF-8 in report.');
        return htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    public static function sheet(array $rows): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><sheetFormatPr defaultRowHeight="15"/><cols><col min="1" max="12" width="24" customWidth="1"/></cols><sheetData>';
        foreach ($rows as $i => $row) {
            $number = $i + 1;
            $xml .= '<row r="'.$number.'">';
            foreach (array_values($row) as $j => $value) {
                if ($j >= 26) throw new \InvalidArgumentException('Unsupported report column count.');
                $cell = chr(65 + $j).$number;
                if (is_int($value) || is_float($value)) {
                    $xml .= '<c r="'.$cell.'" t="n"><v>'.self::xml((string) $value).'</v></c>';
                } else {
                    $xml .= '<c r="'.$cell.'" t="inlineStr"><is><t xml:space="preserve">'.self::xml((string) $value).'</t></is></c>';
                }
            }
            $xml .= '</row>';
        }
        return $xml.'</sheetData></worksheet>';
    }

    public static function render(array $data, array $context,bool $roster=false): string
    {
        $path = tempnam(sys_get_temp_dir(), 'mrit-report-');
        if ($path === false) throw new \RuntimeException('Cannot allocate export file.');
        $zip = new \ZipArchive;
        $opened = false;
        try {
            if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) throw new \RuntimeException('Cannot open export workbook.');
            $opened = true;
            $parts = [
                '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>',
                '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
                'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Report" sheetId="1" r:id="rId1"/><sheet name="Context" sheetId="2" r:id="rId2"/></sheets></workbook>',
                'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/></Relationships>',
                'xl/worksheets/sheet1.xml' => self::sheet($data),
                'xl/worksheets/sheet2.xml' => self::sheet($context),
            ];
            if($roster){
                $parts['xl/worksheets/sheet1.xml']=str_replace('<col min="1" max="12" width="24" customWidth="1"/>','<col min="1" max="4" width="28" style="1" customWidth="1"/>',$parts['xl/worksheets/sheet1.xml']);
                $parts['xl/styles.xml']='<?xml version="1.0" encoding="UTF-8"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
                $parts['[Content_Types].xml']=str_replace('</Types>','<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',$parts['[Content_Types].xml']);
                $parts['xl/_rels/workbook.xml.rels']=str_replace('</Relationships>','<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',$parts['xl/_rels/workbook.xml.rels']);
                unset($parts['xl/worksheets/sheet2.xml']);
                $parts['[Content_Types].xml']=str_replace('<Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>','',$parts['[Content_Types].xml']);
                $parts['xl/workbook.xml']=str_replace(['name="Report"','<sheet name="Context" sheetId="2" r:id="rId2"/>'],['name="Participants"',''],$parts['xl/workbook.xml']);
                $parts['xl/_rels/workbook.xml.rels']=str_replace('<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/>','',$parts['xl/_rels/workbook.xml.rels']);
            }
            foreach ($parts as $name => $content) if (!$zip->addFromString($name, $content)) throw new \RuntimeException('Cannot write export workbook.');
            $closed = $zip->close(); $opened = false;
            if (!$closed) throw new \RuntimeException('Cannot finalize export workbook.');
            $bytes = file_get_contents($path);
            if ($bytes === false) throw new \RuntimeException('Cannot read export workbook.');
            return $bytes;
        } finally {
            if ($opened) $zip->close();
            if (is_file($path)) unlink($path);
        }
    }
}

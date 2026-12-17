<?php

namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Validation\ValidationException;
use ZipArchive;

/** Bounded reader for plain, transitional OOXML rosters; never evaluates formulas. */
final class XlsxRoster
{
    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const PKG = 'http://schemas.openxmlformats.org/package/2006/relationships';
    private const TYPES = 'http://schemas.openxmlformats.org/package/2006/content-types';

    private static function fail(string $message): never
    {
        throw ValidationException::withMessages(['roster' => $message]);
    }

    private static function xml(string $bytes, string $namespace, string $root): DOMDocument
    {
        // Only UTF-8 XML, no DTD/entity declarations, no network or external entities.
        if (!mb_check_encoding($bytes, 'UTF-8') || str_contains($bytes, "\0") || preg_match('/<!\s*(?:DOCTYPE|ENTITY)/i', $bytes)) self::fail('Unsafe XLSX XML.');
        $doc = new DOMDocument();
        $doc->resolveExternals = false;
        $doc->substituteEntities = false;
        if (!@$doc->loadXML($bytes, LIBXML_NONET | LIBXML_COMPACT) || $doc->doctype || $doc->documentElement?->namespaceURI !== $namespace || $doc->documentElement?->localName !== $root) self::fail('Malformed or unsupported XLSX XML.');
        return $doc;
    }

    private static function xpath(DOMDocument $doc): DOMXPath
    {
        $xp = new DOMXPath($doc);
        $xp->registerNamespace('s', self::NS);
        $xp->registerNamespace('r', self::REL);
        $xp->registerNamespace('p', self::PKG);
        $xp->registerNamespace('ct', self::TYPES);
        return $xp;
    }

    private static function text(DOMXPath $xp, DOMElement $node): string
    {
        $value = '';
        foreach ($xp->query('./s:t | ./s:r/s:t', $node) as $part) $value .= $part->textContent;
        return $value;
    }

    public static function read(string $bytes, ?int $selected, bool $inspect,bool $strict=false,int $strictWidth=4): array
    {
        if (!class_exists(ZipArchive::class) || !class_exists(DOMDocument::class)) self::fail('Excel import is unavailable. Ask the organizer or use CSV.');
        if (!str_starts_with($bytes, "PK\x03\x04")) self::fail('Upload a genuine, unencrypted XLSX workbook.');
        $tmp = tempnam(sys_get_temp_dir(), 'mrit-xlsx-');
        if ($tmp === false) self::fail('Unable to read workbook.');
        $zip = new ZipArchive();
        $opened = false;
        try {
            if (file_put_contents($tmp, $bytes) !== strlen($bytes) || $zip->open($tmp, ZipArchive::CHECKCONS | ZipArchive::RDONLY) !== true) self::fail('Malformed or encrypted XLSX workbook.');
            $opened = true;
            if ($zip->numFiles > 200) self::fail('Workbook contains too many ZIP entries.');
            $parts = []; $total = 0; $names = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->statIndex($i);
                if ($entry === false) self::fail('Malformed XLSX archive.');
                $name = $entry['name']; $lower = strtolower($name);
                if (isset($names[$lower]) || !preg_match('~\A(?:[A-Za-z0-9_./-]+|\[Content_Types\]\.xml)\z~D', $name) || str_starts_with($name, '/') || preg_match('~(?:^|/)\.{1,2}(?:/|$)~', $name) || str_contains($name, '//')) self::fail('Unsafe XLSX archive entry.');
                $names[$lower] = true;
                if (($entry['encryption_method'] ?? 0) !== 0 || !in_array($entry['comp_method'], [0, 8], true)) self::fail('Encrypted or unsupported XLSX archive.');
                $total += $entry['size'];
                if ($entry['size'] > 4 * 1024 * 1024 || $total > 12 * 1024 * 1024 || ($entry['size'] > 65536 && $entry['size'] > max(1, $entry['comp_size']) * 200)) self::fail('Workbook exceeds safe decompression limits.');
                if (str_ends_with($name, '/')) continue;
                // Refuse active/embedded content; only strictly checked worksheet email links below are allowed.
                if (!preg_match('~\A(?:\[Content_Types\]\.xml|_rels/\.rels|docProps/(?:core|app|custom)\.xml|xl/(?:workbook|styles|sharedStrings|calcChain)\.xml|xl/_rels/workbook\.xml\.rels|xl/theme/theme[0-9]+\.xml|xl/worksheets/sheet[0-9]+\.xml|xl/worksheets/_rels/sheet[0-9]+\.xml\.rels)\z~D', $name)) self::fail('This workbook contains unsupported Excel features. Save the Participants sheet as CSV (UTF-8), or use the plain Excel template without embedded objects.');
                $data = $zip->getFromIndex($i, $entry['size'] + 1);
                if ($data === false || strlen($data) !== $entry['size']) self::fail('Malformed XLSX archive entry.');
                if (!mb_check_encoding($data, 'UTF-8') || str_contains($data, "\0") || preg_match('/<!\s*(?:DOCTYPE|ENTITY)/i', $data)) self::fail('Unsafe XLSX XML.');
                $parts[$name] = $data;
            }
            foreach (['[Content_Types].xml','_rels/.rels','xl/workbook.xml','xl/_rels/workbook.xml.rels'] as $key) if (!isset($parts[$key])) self::fail('Incomplete XLSX workbook.');
            $ct = self::xpath(self::xml($parts['[Content_Types].xml'], self::TYPES, 'Types'));
            $main = false;
            foreach ($ct->query('/ct:Types/*') as $type) {
                $mime = $type->getAttribute('ContentType');
                if (preg_match('/macro|vba|externalLink|oleObject|activeX/i', $mime)) self::fail('Macros and external content are not permitted.');
                if ($type->getAttribute('PartName') === '/xl/workbook.xml' && $mime === 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml') $main = true;
            }
            if (!$main) self::fail('Only ordinary XLSX workbooks are supported.');
            $targets = []; $rootWorkbook = false;
            foreach (['_rels/.rels', 'xl/_rels/workbook.xml.rels'] as $key) {
                $rels = self::xpath(self::xml($parts[$key], self::PKG, 'Relationships'));
                $ids = [];
                foreach ($rels->query('/p:Relationships/p:Relationship') as $rel) {
                    $id = $rel->getAttribute('Id'); $target = $rel->getAttribute('Target'); $type = $rel->getAttribute('Type');
                    if ($id === '' || isset($ids[$id]) || !in_array($rel->getAttribute('TargetMode'), ['', 'Internal'], true) || !preg_match('~\A/?[A-Za-z0-9_./-]+\z~D', $target) || preg_match('~(?:^|/)\.{1,2}(?:/|$)~', $target)) self::fail('Unsafe or external XLSX relationship.');
                    $ids[$id] = true;
                    $path = str_starts_with($target, '/') ? substr($target, 1) : ($key === '_rels/.rels' ? '' : 'xl/').$target;
                    if (!isset($parts[$path])) self::fail('Missing XLSX relationship target.');
                    if ($key === '_rels/.rels' && $type === self::REL.'/officeDocument' && $path === 'xl/workbook.xml') $rootWorkbook = true;
                    if ($key !== '_rels/.rels' && $type === self::REL.'/worksheet') {
                        if (!preg_match('~\Axl/worksheets/sheet[0-9]+\.xml\z~D', $path)) self::fail('Unsupported worksheet path.');
                        $targets[$id] = $path;
                    }
                    if (preg_match('/externalLink|vba|oleObject|activeX|hyperlink/i', $type)) self::fail('External or active workbook content is not permitted.');
                }
            }
            if (!$rootWorkbook) self::fail('Missing XLSX workbook relationship.');
            $book = self::xpath(self::xml($parts['xl/workbook.xml'], self::NS, 'workbook'));
            if ($book->query('//s:externalReferences | //s:definedNames/s:definedName')->length) self::fail('External references and defined names are not supported in roster workbooks.');
            $sheets = []; $paths = []; $index = 0; $used = [];
            foreach ($book->query('/s:workbook/s:sheets/s:sheet') as $sheet) {
                $path = $targets[$sheet->getAttributeNS(self::REL, 'id')] ?? null;
                $name = $sheet->getAttribute('name');
                if ($path === null || isset($used[$path]) || $name === '' || mb_strlen($name) > 31 || preg_match('/[\x00-\x1f\x7f]/u', $name)) self::fail('Invalid worksheet definition.');
                $used[$path] = true;
                if (in_array($sheet->getAttribute('state'), ['', 'visible'], true)) { $sheets[] = ['id'=>$index,'name'=>$name]; $paths[$index] = $path; }
                $index++;
            }
            if (!$sheets || $index > 20) self::fail('Workbook must contain 1–20 worksheets, with a visible roster sheet.');
            // Excel often turns typed email addresses into mailto hyperlinks. Those
            // metadata relationships are never followed. Only a plain mailto address
            // is allowed, only on a worksheet, and only on column B (the email column).
            $emailLinks = [];
            foreach ($parts as $path => $data) {
                if (!preg_match('~\Axl/worksheets/_rels/(sheet[0-9]+\.xml)\.rels\z~D', $path, $match)) continue;
                $sheetPath = 'xl/worksheets/'.$match[1];
                if (!isset($parts[$sheetPath])) self::fail('Worksheet relationship has no matching sheet.');
                $rels = self::xpath(self::xml($data,self::PKG,'Relationships'));
                foreach ($rels->query('/p:Relationships/p:Relationship') as $rel) {
                    $id=$rel->getAttribute('Id'); $target=$rel->getAttribute('Target');
                    $address=str_starts_with($target,'mailto:')?substr($target,7):'';
                    if ($id==='' || isset($emailLinks[$sheetPath][$id]) || $rel->getAttribute('Type')!==self::REL.'/hyperlink'
                        || $rel->getAttribute('TargetMode')!=='External' || strlen($address)>254
                        || strpbrk($address,"?&#%\r\n")!==false || !filter_var($address,FILTER_VALIDATE_EMAIL)) {
                        self::fail('Only ordinary email-address hyperlinks are allowed in the roster. Remove other links or save as CSV.');
                    }
                    $emailLinks[$sheetPath][$id]=strtolower($address);
                }
            }
            // Validate every sheet for formulas, external links, and unexpected embedded features.
            $documents = [];
            foreach ($parts as $path => $data) if (preg_match('~\Axl/worksheets/sheet[0-9]+\.xml\z~D', $path)) {
                $xp = self::xpath(self::xml($data, self::NS, 'worksheet'));
                if ($xp->query('//s:f | //s:oleObjects | //s:controls | //s:drawing | //s:legacyDrawing | //s:tableParts | //s:conditionalFormatting | //s:dataValidations')->length) self::fail('Formulas and advanced worksheet objects are not supported. Paste values into a plain workbook.');
                $usedLinks=[];
                foreach ($xp->query('//s:hyperlinks/s:hyperlink') as $link) {
                    $ref=$link->getAttribute('ref');$id=$link->getAttributeNS(self::REL,'id');
                    if (!preg_match('/\AB[1-9][0-9]{0,6}\z/D',$ref)
                        || $link->hasAttribute('location') || !isset($emailLinks[$path][$id]) || isset($usedLinks[$id]) || isset($usedLinks[$ref])) {
                        self::fail('Only email-address hyperlinks in column B are allowed. Remove other links or save as CSV.');
                    }
                    $usedLinks[$id]=true;$usedLinks[$ref]=true;
                }
                foreach (array_keys($emailLinks[$path]??[]) as $id) if (!isset($usedLinks[$id])) self::fail('Unused worksheet hyperlink relationship.');
                $documents[$path] = $xp;
            }
            if ($selected === null) {
                if (!$inspect && count($sheets) !== 1 && (!$strict || !in_array('participants',array_map(fn($s)=>strtolower($s['name']),$sheets),true))) self::fail('Use the Participants worksheet in the provided template.');
                $selected = $sheets[0]['id'];
                foreach ($sheets as $sheet) if (strcasecmp($sheet['name'], 'Participants') === 0) $selected = $sheet['id'];
            }
            if (!isset($paths[$selected])) self::fail('Choose a valid visible roster worksheet.');
            $shared = [];
            if (isset($parts['xl/sharedStrings.xml'])) {
                $xp = self::xpath(self::xml($parts['xl/sharedStrings.xml'], self::NS, 'sst'));
                foreach ($xp->query('/s:sst/s:si') as $item) {
                    if (count($shared) >= 20000) self::fail('Workbook contains too many shared strings.');
                    $shared[] = self::text($xp, $item);
                }
            }
            $xp = $documents[$paths[$selected]];
            $selectedLinks=[];
            foreach ($xp->query('//s:hyperlinks/s:hyperlink') as $link) {
                $selectedLinks[$link->getAttribute('ref')]=$emailLinks[$paths[$selected]][$link->getAttributeNS(self::REL,'id')];
            }
            if ($xp->query('//s:mergeCells')->length) self::fail('Unmerge cells in the selected roster sheet.');
            $rows = []; $width = 0; $previous = 0; $cellCount = 0;
            foreach ($xp->query('/s:worksheet/s:sheetData/s:row') as $row) {
                $line = $row->getAttribute('r');
                if (!preg_match('/\A[1-9][0-9]{0,6}\z/D', $line) || (int)$line <= $previous || (int)$line > 1048576) self::fail('Invalid XLSX row number.');
                $previous = (int)$line; $cells = []; $seen = [];
                foreach ($xp->query('./s:c', $row) as $cell) {
                    if (++$cellCount > 30000) self::fail('Selected worksheet is too large.');
                    if (!preg_match('/\A([A-Z]{1,3})([1-9][0-9]{0,6})\z/D', $cell->getAttribute('r'), $m) || $m[2] !== $line) self::fail('Invalid XLSX cell reference at row '.$line.'.');
                    $col = 0; foreach (str_split($m[1]) as $letter) $col = $col*26+ord($letter)-64;
                    if (isset($seen[$col]) || $col > 16384) self::fail('Invalid or repeated XLSX cell.');
                    $seen[$col] = true;
                    if ($strict && $col > $strictWidth) continue;
                    $type = $cell->getAttribute('t'); $v = $xp->query('./s:v', $cell);
                    $inline = $xp->query('./s:is', $cell);
                    if ($v->length > 1 || $inline->length > 1 || ($v->length && $inline->length)) self::fail('Malformed XLSX cell.');
                    $value = $v->item(0)?->textContent ?? '';
                    if ($type === 'inlineStr') $value = $inline->length ? self::text($xp, $inline->item(0)) : '';
                    elseif ($type === 's') {
                        if (!preg_match('/\A(?:0|[1-9][0-9]{0,5})\z/D', $value) || !array_key_exists((int)$value, $shared)) self::fail('Invalid shared string at row '.$line.'.');
                        $value = $shared[(int)$value];
                    } elseif (!in_array($type, ['', 'n'], true) || ($value !== '' && !preg_match('/\A[0-9]+(?:\.[0-9]+)?\z/D', $value))) self::fail('Row '.$line.': unsupported cell type. Format roster values as text.');
                    $value = trim($value);
                    if (isset($selectedLinks[$cell->getAttribute('r')])) {
                        if (strtolower($value)!==$selectedLinks[$cell->getAttribute('r')]) self::fail('Row '.$line.': email link differs from the visible email address. Remove the link.');
                        unset($selectedLinks[$cell->getAttribute('r')]);
                    }
                    if ($value === '') continue;
                    if ($col > 30) self::fail('Row '.$line.': roster exceeds 30 columns.');
                    $width = max($width, $col); $cells[$col-1] = $value;
                }
                if ($strict && $strictWidth===8 && !$rows) {
                    if (!array_intersect_key($cells,array_fill(0,4,true))) { $width=0; continue; }
                    $headers=array_map(fn($i)=>$cells[$i]??'',range(4,7));
                    if ($headers!==BulkRoster::DETAIL_COLUMNS) { $strictWidth=4; $cells=array_intersect_key($cells,array_fill(0,4,true)); $width=min($width,4); }
                }
                if ($cells) { $rows[] = ['line'=>(int)$line,'cells'=>$cells]; if (count($rows)>501) self::fail('Roster exceeds 500 participants plus one header.'); }
            }
            if ($selectedLinks) self::fail('Email hyperlink has no matching roster cell.');
            if (!$rows && !$inspect) self::fail('Selected roster worksheet is empty.');
            foreach ($rows as &$row) { $cells = array_fill(0, $width, ''); foreach ($row['cells'] as $col=>$value) $cells[$col]=$value; $row['cells']=$cells; } unset($row);
            return ['rows'=>$rows,'worksheets'=>$sheets,'worksheet'=>$selected];
        } finally {
            if ($opened) $zip->close();
            @unlink($tmp);
        }
    }
}

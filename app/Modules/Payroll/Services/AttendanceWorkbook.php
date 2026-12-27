<?php

namespace App\Modules\Payroll\Services;

use DOMDocument;
use DOMXPath;
use Illuminate\Validation\ValidationException;
use ZipArchive;

/** A deliberately narrow XLSX format for attendance exchange. */
final class AttendanceWorkbook
{
    public const HEADERS = ['user_id', 'نام', 'تاریخ', 'ورود', 'خروج', 'مرخصی ساعتی', 'دورکاری', 'تعداد ناهار'];

    public function write(array $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'attendance-');
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Cannot create workbook.');
        }
        $xml = '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
        foreach (array_merge([self::HEADERS], $rows) as $index => $row) {
            $xml .= '<row r="'.($index + 1).'">';
            foreach (array_values($row) as $i => $value) {
                $ref = chr(65 + $i).($index + 1);
                $xml .= '<c r="'.$ref.'" t="inlineStr"><is><t xml:space="preserve">'.htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</t></is></c>';
            }
            $xml .= '</row>';
        }
        $xml .= '</sheetData></worksheet>';
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Attendance" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
        $zip->addFromString('xl/worksheets/sheet1.xml', $xml);
        $zip->close();

        return $path;
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['file' => 'فایل اکسل معتبر نیست. از الگوی خروجی ساعت کاری استفاده کنید.']);
    }

    private function document(string $xml): DOMXPath
    {
        if (stripos($xml, '<!DOCTYPE') !== false || strlen($xml) > 20 * 1024 * 1024) {
            $this->invalid();
        }
        $doc = new DOMDocument;
        if (! @$doc->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT)) {
            $this->invalid();
        }
        $xpath = new DOMXPath($doc);
        $xpath->registerNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

        return $xpath;
    }

    public function read(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            $this->invalid();
        }
        try {
            foreach (['xl/worksheets/sheet1.xml', 'xl/sharedStrings.xml'] as $name) {
                $stat = $zip->statName($name);
                if ($stat && $stat['size'] > 20 * 1024 * 1024) {
                    $this->invalid();
                }
            }
            $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
            if ($sheet === false) {
                $this->invalid();
            }
            $strings = [];
            $shared = $zip->getFromName('xl/sharedStrings.xml');
            if ($shared !== false) {
                foreach ($this->document($shared)->query('//s:si') as $item) {
                    $strings[] = $item->textContent;
                }
            }
            $xpath = $this->document($sheet);
            $rows = [];
            foreach ($xpath->query('//s:sheetData/s:row') as $row) {
                $cells = array_fill(0, 8, '');
                foreach ($xpath->query('s:c', $row) as $cell) {
                    if ($xpath->query('s:f', $cell)->length || ! preg_match('/^([A-H])\d+$/', $cell->getAttribute('r'), $match)) {
                        $this->invalid();
                    }
                    $value = $xpath->query('s:v', $cell)->item(0)?->textContent ?? '';
                    $type = $cell->getAttribute('t');
                    if ($type === 's') {
                        if (! ctype_digit($value) || ! array_key_exists((int) $value, $strings)) {
                            $this->invalid();
                        }
                        $value = $strings[(int) $value];
                    } elseif ($type === 'inlineStr') {
                        $value = $xpath->query('s:is', $cell)->item(0)?->textContent ?? '';
                    }
                    $cells[ord($match[1]) - 65] = trim($value);
                }
                if (array_filter($cells, fn ($v) => $v !== '')) {
                    $rows[] = $cells;
                }
                if (count($rows) > 10001) {
                    $this->invalid();
                }
            }
            if (array_shift($rows) !== self::HEADERS) {
                $this->invalid();
            }

            return $rows;
        } finally {
            $zip->close();
        }
    }
}

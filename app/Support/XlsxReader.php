<?php

namespace App\Support;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Minimal .xlsx reader: returns the cell values of the first worksheet.
 *
 * Uses ZipArchive when the PHP zip extension is enabled, otherwise falls back
 * to a small built-in zip reader (needs only zlib), so no Composer package
 * or php.ini change is required.
 */
class XlsxReader
{
    /** @var array<string, string> */
    private array $files = [];

    /**
     * @return list<list<string>> Rows of the first worksheet, each a list of cell strings (column A = index 0).
     */
    public function readFirstSheet(string $path): array
    {
        $this->files = [];
        $this->openArchive($path);

        $sharedStrings = $this->readSharedStrings();
        $sheetXml = $this->entry($this->firstSheetPath());
        $sheet = $this->xml($sheetXml);

        $rows = [];
        foreach ($sheet->sheetData->row ?? [] as $row) {
            $cells = [];
            foreach ($row->c as $c) {
                $ref = (string) $c['r'];
                $col = $ref !== '' ? $this->columnIndex($ref) : count($cells);
                $cells[$col] = $this->cellValue($c, $sharedStrings);
            }
            if ($cells === []) {
                $rows[] = [];

                continue;
            }
            $max = max(array_keys($cells));
            $line = [];
            for ($i = 0; $i <= $max; $i++) {
                $line[] = $cells[$i] ?? '';
            }
            $rowNumber = (int) $row['r'];
            if ($rowNumber > 0) {
                // Keep blank rows in place so row positions stay true to the sheet.
                while (count($rows) < $rowNumber - 1) {
                    $rows[] = [];
                }
            }
            $rows[] = $line;
        }

        return $rows;
    }

    /** @param  list<string>  $sharedStrings */
    private function cellValue(SimpleXMLElement $c, array $sharedStrings): string
    {
        $type = (string) $c['t'];

        if ($type === 'inlineStr') {
            return trim($this->richText($c->is));
        }

        $v = isset($c->v) ? (string) $c->v : '';

        if ($type === 's') {
            return trim($sharedStrings[(int) $v] ?? '');
        }

        if ($type === '' || $type === 'n') {
            // Whole numbers (BBL, year) can be written as 4.03312E9 or 2025.0; return them as plain digits.
            if ($v !== '' && is_numeric($v) && floor((float) $v) == (float) $v && abs((float) $v) < 1e15) {
                return sprintf('%.0f', (float) $v);
            }
        }

        return trim($v);
    }

    /** @return list<string> */
    private function readSharedStrings(): array
    {
        if (! isset($this->files['xl/sharedStrings.xml'])) {
            return [];
        }
        $xml = $this->xml($this->files['xl/sharedStrings.xml']);
        $strings = [];
        foreach ($xml->si as $si) {
            $strings[] = $this->richText($si);
        }

        return $strings;
    }

    private function richText(?SimpleXMLElement $node): string
    {
        if ($node === null) {
            return '';
        }
        if (isset($node->t)) {
            return (string) $node->t;
        }
        $text = '';
        foreach ($node->r as $run) {
            $text .= (string) $run->t;
        }

        return $text;
    }

    private function firstSheetPath(): string
    {
        // Resolve the first <sheet> in workbook.xml through its relationship; fall back to sheet1.xml.
        if (isset($this->files['xl/workbook.xml'], $this->files['xl/_rels/workbook.xml.rels'])) {
            $workbook = $this->xml($this->files['xl/workbook.xml']);
            $sheet = $workbook->sheets->sheet[0] ?? null;
            if ($sheet !== null) {
                $rId = (string) $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
                $rels = $this->xml($this->files['xl/_rels/workbook.xml.rels']);
                foreach ($rels->Relationship as $rel) {
                    if ((string) $rel['Id'] === $rId) {
                        $target = ltrim((string) $rel['Target'], '/');
                        $path = str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
                        if (isset($this->files[$path])) {
                            return $path;
                        }
                    }
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    private function columnIndex(string $cellRef): int
    {
        $letters = preg_replace('/[^A-Z]/', '', strtoupper($cellRef)) ?? '';
        $index = 0;
        foreach (str_split($letters) as $ch) {
            $index = $index * 26 + (ord($ch) - 64);
        }

        return max(0, $index - 1);
    }

    private function entry(string $name): string
    {
        if (! isset($this->files[$name])) {
            throw new RuntimeException("The spreadsheet is missing {$name}.");
        }

        return $this->files[$name];
    }

    private function xml(string $content): SimpleXMLElement
    {
        $xml = simplexml_load_string($content, SimpleXMLElement::class, LIBXML_NONET);
        if ($xml === false) {
            throw new RuntimeException('The spreadsheet contains invalid XML.');
        }

        return $xml;
    }

    private function wanted(string $name): bool
    {
        return $name === 'xl/sharedStrings.xml'
            || $name === 'xl/workbook.xml'
            || $name === 'xl/_rels/workbook.xml.rels'
            || str_starts_with($name, 'xl/worksheets/sheet');
    }

    private function openArchive(string $path): void
    {
        if (class_exists(ZipArchive::class)) {
            $zip = new ZipArchive;
            if ($zip->open($path) !== true) {
                throw new RuntimeException('The file is not a valid .xlsx spreadsheet.');
            }
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                if ($this->wanted($name)) {
                    $this->files[$name] = (string) $zip->getFromIndex($i);
                }
            }
            $zip->close();

            return;
        }

        $this->openArchiveWithoutZipExtension($path);
    }

    /** Reads a zip's central directory and inflates the entries we need (stored or deflated). */
    private function openArchiveWithoutZipExtension(string $path): void
    {
        $data = @file_get_contents($path);
        if ($data === false) {
            throw new RuntimeException('Could not read the uploaded file.');
        }

        $eocd = strrpos($data, "PK\x05\x06");
        if ($eocd === false) {
            throw new RuntimeException('The file is not a valid .xlsx spreadsheet.');
        }
        $end = $this->unpackBytes('vdisk/vcdDisk/vdiskEntries/ventries/VcdSize/VcdOffset', substr($data, $eocd + 4, 16));
        $offset = $end['cdOffset'];

        for ($i = 0; $i < $end['entries']; $i++) {
            if (substr($data, $offset, 4) !== "PK\x01\x02") {
                throw new RuntimeException('The spreadsheet zip directory is corrupt.');
            }
            $h = $this->unpackBytes('vmadeBy/vversion/vflags/vmethod/vtime/vdate/Vcrc/VcompSize/VsizeRaw/vnameLen/vextraLen/vcommentLen/vdisk/vintAttr/VextAttr/VlocalOffset', substr($data, $offset + 4, 42));
            $name = substr($data, $offset + 46, $h['nameLen']);
            $offset += 46 + $h['nameLen'] + $h['extraLen'] + $h['commentLen'];

            if (! $this->wanted($name)) {
                continue;
            }

            $local = $this->unpackBytes('vnameLen/vextraLen', substr($data, $h['localOffset'] + 26, 4));
            $start = $h['localOffset'] + 30 + $local['nameLen'] + $local['extraLen'];
            $raw = substr($data, $start, $h['compSize']);

            $content = match ($h['method']) {
                0 => $raw,
                8 => @gzinflate($raw),
                default => false,
            };
            if ($content === false) {
                throw new RuntimeException("Could not decompress {$name} from the spreadsheet.");
            }
            $this->files[$name] = $content;
        }
    }

    /**
     * unpack() for the zip headers above, which only use integer formats.
     *
     * @return array<string, int>
     */
    private function unpackBytes(string $format, string $bytes): array
    {
        $values = unpack($format, $bytes);
        if ($values === false) {
            throw new RuntimeException('The spreadsheet zip directory is corrupt.');
        }

        /** @var array<string, int> $values */
        return $values;
    }
}

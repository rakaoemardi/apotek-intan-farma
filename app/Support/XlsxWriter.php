<?php

namespace App\Support;

use RuntimeException;

/**
 * Minimal, dependency-free Open XML workbook writer. Inline strings are always
 * text (never formulas). The ZIP archive uses stored entries and temp streams,
 * so the application does not need ext-zip or a spreadsheet Composer package.
 */
final class XlsxWriter
{
    public const HEADER = 1;
    public const MONEY = 2;
    public const INTEGER = 3;
    public const DATE_TIME = 4;
    public const TITLE = 5;
    public const LABEL = 6;

    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const PACKAGE_REL = 'http://schemas.openxmlformats.org/package/2006/relationships';
    private const CONTENT_TYPES = 'http://schemas.openxmlformats.org/package/2006/content-types';
    private const XML = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';

    private $archive;
    private array $directory = [];
    private array $sheets = [];

    public function __construct(string $filename)
    {
        $this->archive = fopen($filename, 'wb');
        if ($this->archive === false) {
            throw new RuntimeException('Tidak dapat membuat file Excel.');
        }
    }

    /**
     * Each row contains scalar cells, or [value, style] cells.
     * Sheets with a header row can be frozen and auto-filtered.
     */
    public function addSheet(string $name, array $widths, iterable $rows, bool $table = false): void
    {
        $sheet = tmpfile();
        if ($sheet === false) {
            throw new RuntimeException('Tidak dapat membuat lembar Excel sementara.');
        }
        try {
            self::write($sheet, self::XML.'<worksheet xmlns="'.self::NS.'"><sheetViews><sheetView workbookViewId="0">'
                .($table ? '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/><selection pane="bottomLeft" activeCell="A2" sqref="A2"/>' : '')
                .'</sheetView></sheetViews><sheetFormatPr defaultRowHeight="15"/><cols>');
            foreach ($widths as $index => $width) {
                $col = $index + 1;
                self::write($sheet, '<col min="'.$col.'" max="'.$col.'" width="'.(float) $width.'" customWidth="1"/>');
            }
            self::write($sheet, '</cols><sheetData>');
            $rowNumber = 0;
            foreach ($rows as $row) {
                $rowNumber++;
                self::write($sheet, '<row r="'.$rowNumber.'">');
                foreach (array_values($row) as $index => $cell) {
                    [$value, $style] = is_array($cell) ? $cell : [$cell, 0];
                    $ref = self::column($index + 1).$rowNumber;
                    $styleAttribute = $style ? ' s="'.(int) $style.'"' : '';
                    if ($value === null) {
                        self::write($sheet, '<c r="'.$ref.'"'.$styleAttribute.'/>');
                    } elseif (is_int($value) || is_float($value)) {
                        if (is_float($value) && !is_finite($value)) {
                            throw new RuntimeException('Nilai numerik laporan tidak valid.');
                        }
                        self::write($sheet, '<c r="'.$ref.'"'.$styleAttribute.'><v>'
                            .json_encode($value, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION).'</v></c>');
                    } else {
                        self::write($sheet, '<c r="'.$ref.'"'.$styleAttribute.' t="inlineStr"><is><t xml:space="preserve">'
                            .self::escape((string) $value).'</t></is></c>');
                    }
                }
                self::write($sheet, '</row>');
            }
            self::write($sheet, '</sheetData>');
            if ($table && $rowNumber > 0) {
                self::write($sheet, '<autoFilter ref="A1:'.self::column(count($widths)).$rowNumber.'"/>');
            }
            self::write($sheet, '</worksheet>');
            $index = count($this->sheets) + 1;
            $this->addPart('xl/worksheets/sheet'.$index.'.xml', $sheet);
            $this->sheets[] = $name;
        } finally {
            fclose($sheet);
        }
    }

    public function finish(): void
    {
        $types = self::XML.'<Types xmlns="'.self::CONTENT_TYPES.'">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
        $workbook = self::XML.'<workbook xmlns="'.self::NS.'" xmlns:r="'.self::REL.'"><bookViews><workbookView/></bookViews><sheets>';
        $rels = self::XML.'<Relationships xmlns="'.self::PACKAGE_REL.'">';
        foreach ($this->sheets as $index => $name) {
            $id = $index + 1;
            $types .= '<Override PartName="/xl/worksheets/sheet'.$id.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $workbook .= '<sheet name="'.self::escape($name).'" sheetId="'.$id.'" r:id="rId'.$id.'"/>';
            $rels .= '<Relationship Id="rId'.$id.'" Type="'.self::REL.'/worksheet" Target="worksheets/sheet'.$id.'.xml"/>';
        }
        $rels .= '<Relationship Id="rId'.(count($this->sheets) + 1).'" Type="'.self::REL.'/styles" Target="styles.xml"/></Relationships>';
        $this->addText('[Content_Types].xml', $types.'</Types>');
        $this->addText('_rels/.rels', self::XML.'<Relationships xmlns="'.self::PACKAGE_REL.'"><Relationship Id="rId1" Type="'.self::REL.'/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $this->addText('xl/workbook.xml', $workbook.'</sheets></workbook>');
        $this->addText('xl/_rels/workbook.xml.rels', $rels);
        $this->addText('xl/styles.xml', self::styles());

        $start = ftell($this->archive);
        if ($start === false || $start > 0xffffffff) {
            throw new RuntimeException('File Excel melebihi batas ZIP.');
        }
        $central = implode('', $this->directory);
        self::write($this->archive, $central);
        $count = count($this->directory);
        self::write($this->archive, pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, strlen($central), $start, 0));
        $this->close();
    }

    public function close(): void
    {
        if (is_resource($this->archive)) {
            fclose($this->archive);
        }
    }

    private function addText(string $name, string $content): void
    {
        $stream = fopen('php://temp', 'w+b');
        if ($stream === false) {
            throw new RuntimeException('Tidak dapat membuat data Excel.');
        }
        try {
            self::write($stream, $content);
            $this->addPart($name, $stream);
        } finally {
            fclose($stream);
        }
    }

    private function addPart(string $name, $stream): void
    {
        $stat = fstat($stream);
        $size = $stat['size'] ?? null;
        $offset = ftell($this->archive);
        if ($size === null || $offset === false || $size > 0xffffffff || $offset > 0xffffffff) {
            throw new RuntimeException('File Excel melebihi batas ZIP.');
        }
        rewind($stream);
        $hash = hash_init('crc32b');
        if (hash_update_stream($hash, $stream) !== $size) {
            throw new RuntimeException('Tidak dapat membaca data Excel.');
        }
        $crc = (int) hexdec(hash_final($hash));
        rewind($stream);
        $nameLength = strlen($name);
        // ZIP local header and central directory (store method, fixed DOS date).
        self::write($this->archive, pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 0, 0, 33,
            $crc, $size, $size, $nameLength, 0).$name);
        if (stream_copy_to_stream($stream, $this->archive) !== $size) {
            throw new RuntimeException('Tidak dapat menulis data Excel.');
        }
        $this->directory[] = pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 0, 0, 33,
            $crc, $size, $size, $nameLength, 0, 0, 0, 0, 0, $offset).$name;
    }

    private static function write($stream, string $data): void
    {
        while ($data !== '') {
            $written = fwrite($stream, $data);
            if ($written === false || $written === 0) {
                throw new RuntimeException('Tidak dapat menulis file Excel.');
            }
            $data = substr($data, $written);
        }
    }

    private static function column(int $number): string
    {
        $name = '';
        while ($number > 0) {
            $number--;
            $name = chr(65 + $number % 26).$name;
            $number = intdiv($number, 26);
        }
        return $name;
    }

    private static function escape(string $value): string
    {
        $value = mb_scrub($value, 'UTF-8');
        $value = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value) ?? '';
        // Prevent literal Open XML escape sequences from being reinterpreted.
        $value = preg_replace_callback('/_x[0-9A-Fa-f]{4}_/', fn ($match) => '_x005F_'.substr($match[0], 1), $value) ?? $value;
        return htmlspecialchars(mb_substr($value, 0, 32767, 'UTF-8'), ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function styles(): string
    {
        return self::XML.<<<'XML'
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  <numFmts count="2">
    <numFmt numFmtId="164" formatCode="&quot;Rp&quot; #,##0.00;[Red]-&quot;Rp&quot; #,##0.00"/>
    <numFmt numFmtId="165" formatCode="dd/mm/yyyy hh:mm"/>
  </numFmts>
  <fonts count="4">
    <font><sz val="11"/><name val="Calibri"/></font>
    <font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>
    <font><b/><sz val="15"/><color rgb="FF075C43"/><name val="Calibri"/></font>
    <font><b/><sz val="11"/><name val="Calibri"/></font>
  </fonts>
  <fills count="3">
    <fill><patternFill patternType="none"/></fill>
    <fill><patternFill patternType="gray125"/></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FF087F5B"/><bgColor indexed="64"/></patternFill></fill>
  </fills>
  <borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>
  <cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
  <cellXfs count="7">
    <xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>
    <xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>
    <xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>
    <xf numFmtId="3" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>
    <xf numFmtId="165" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>
    <xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>
    <xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyFont="1"/>
  </cellXfs>
  <cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>
</styleSheet>
XML;
    }
}

<?php

namespace App\Services;

use Dompdf\Dompdf;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use PharData;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class ReportExport
{
    private const XML = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';

    private const OFFICE = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const PACKAGE = 'http://schemas.openxmlformats.org/package/2006/relationships';

    private const SHEET = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const WORD = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    public function download(string $format, string $type, array $document): Response
    {
        $name = "inventra-{$type}.{$format}";
        if ($format === 'pdf') {
            $pdf = new Dompdf(['isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans']);
            $document['rows'] = $this->pdfRows($document['rows']);
            $pdf->loadHtml(view('reports.pdf', $document)->render(), 'UTF-8');
            $pdf->setPaper('A4', 'landscape');
            $pdf->render();

            return response($pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$name.'"', 'Cache-Control' => 'private, no-store']);
        }

        $destination = storage_path('app/private/exports');
        File::ensureDirectoryExists($destination);
        $path = $destination.'/'.Str::uuid().'.zip';
        try {
            $archive = new PharData($path);
            $parts = $format === 'xlsx' ? $this->spreadsheet($document) : $this->word($document);
            foreach ($parts as $file => $xml) {
                $archive->addFromString($file, self::XML.$xml);
            }
            unset($archive);
            clearstatcache(true, $path);
        } catch (Throwable $exception) {
            File::delete($path);
            throw $exception;
        }

        $contentType = $format === 'xlsx' ? 'spreadsheetml.sheet' : 'wordprocessingml.document';

        return response()->download($path, $name, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.'.$contentType, 'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend();
    }

    private function pdfRows(iterable $rows): iterable
    {
        // Dompdf keeps a table row on one page. Split unusually long cells into continuation rows.
        foreach ($rows as $row) {
            $columns = array_map(fn (string $cell) => mb_str_split($cell, 220), $row);
            for ($index = 0, $count = max(array_map('count', $columns)); $index < $count; $index++) {
                yield array_map(fn (array $parts) => $parts[$index] ?? '', $columns);
            }
        }
    }

    private function spreadsheet(array $document): array
    {
        $styles = '<styleSheet xmlns="'.self::SHEET.'">'
            .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF2455C7"/><bgColor indexed="64"/></patternFill></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="3"><xf xfId="0" numFmtId="0" fontId="0" fillId="0" borderId="0"/><xf xfId="0" numFmtId="0" fontId="1" fillId="2" borderId="0" applyFont="1" applyFill="1"/><xf xfId="0" numFmtId="0" fontId="0" fillId="0" borderId="0" applyAlignment="1"><alignment wrapText="1" vertical="top"/></xf></cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
        $sheet = '<worksheet xmlns="'.self::SHEET.'"><cols>';
        foreach ($document['headings'] as $index => $heading) {
            $column = $index + 1;
            $width = in_array($heading, ['Peralatan dan kondisi', 'Keterangan', 'Peralatan'], true) ? 39 : 23;
            $sheet .= "<col min=\"{$column}\" max=\"{$column}\" width=\"{$width}\" customWidth=\"1\"/>";
        }
        $sheet .= '</cols><sheetData>';
        $line = 0;
        foreach ($document['metadata'] as $meta) {
            $sheet .= $this->sheetRow([$meta], ++$line, $line === 1 ? 1 : 0);
        }
        $sheet .= $this->sheetRow($document['headings'], ++$line, 1);
        foreach ($document['rows'] as $row) {
            $sheet .= $this->sheetRow($row, ++$line, 2);
        }

        return [
            '[Content_Types].xml' => $this->contentTypes([
                'xl/workbook.xml' => 'spreadsheetml.sheet.main+xml',
                'xl/worksheets/sheet1.xml' => 'spreadsheetml.worksheet+xml',
                'xl/styles.xml' => 'spreadsheetml.styles+xml',
            ]),
            '_rels/.rels' => $this->relationships(['officeDocument' => 'xl/workbook.xml']),
            'xl/workbook.xml' => '<workbook xmlns="'.self::SHEET.'" xmlns:r="'.self::OFFICE.'"><sheets><sheet name="Laporan" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => $this->relationships(['worksheet' => 'worksheets/sheet1.xml', 'styles' => 'styles.xml']),
            'xl/worksheets/sheet1.xml' => $sheet.'</sheetData></worksheet>',
            'xl/styles.xml' => $styles,
        ];
    }

    private function sheetRow(array $cells, int $line, int $style): string
    {
        $content = '';
        foreach (array_values($cells) as $index => $cell) {
            $address = chr(65 + $index).$line;
            $content .= "<c r=\"{$address}\" s=\"{$style}\" t=\"inlineStr\"><is><t xml:space=\"preserve\">"
                .$this->escape($cell).'</t></is></c>';
        }

        return '<row r="'.$line.'">'.$content.'</row>';
    }

    private function word(array $document): array
    {
        $xml = '<w:document xmlns:w="'.self::WORD.'"><w:body>';
        foreach ($document['metadata'] as $index => $meta) {
            $xml .= $this->paragraph($meta, $index === 0, $index === 0 ? 30 : 20);
        }
        $xml .= '<w:tbl><w:tblPr><w:tblW w:w="5000" w:type="pct"/>'
            .'<w:tblBorders><w:top w:val="single" w:sz="6" w:color="DCE5F4"/><w:bottom w:val="single" w:sz="6" w:color="DCE5F4"/><w:insideH w:val="single" w:sz="6" w:color="DCE5F4"/><w:insideV w:val="single" w:sz="6" w:color="DCE5F4"/></w:tblBorders><w:tblLayout w:type="fixed"/></w:tblPr>';
        $width = intdiv(15000, count($document['headings']));
        $xml .= '<w:tblGrid>'.str_repeat('<w:gridCol w:w="'.$width.'"/>', count($document['headings'])).'</w:tblGrid>';
        $xml .= $this->wordRow($document['headings'], $width, true);
        foreach ($document['rows'] as $row) {
            $xml .= $this->wordRow($row, $width);
        }
        $xml .= '</w:tbl><w:sectPr><w:pgSz w:w="16838" w:h="11906" w:orient="landscape"/>'
            .'<w:pgMar w:top="850" w:right="850" w:bottom="850" w:left="850" w:header="420" w:footer="420" w:gutter="0"/></w:sectPr></w:body></w:document>';

        return [
            '[Content_Types].xml' => $this->contentTypes(['word/document.xml' => 'wordprocessingml.document.main+xml']),
            '_rels/.rels' => $this->relationships(['officeDocument' => 'word/document.xml']),
            'word/document.xml' => $xml,
        ];
    }

    private function wordRow(array $cells, int $width, bool $header = false): string
    {
        $xml = '<w:tr>'.($header ? '<w:trPr><w:tblHeader/></w:trPr>' : '');
        foreach ($cells as $cell) {
            $xml .= '<w:tc><w:tcPr><w:tcW w:w="'.$width.'" w:type="dxa"/>'
                .($header ? '<w:shd w:fill="EAF0FF"/>' : '').'</w:tcPr>'.$this->paragraph($cell, $header, 18).'</w:tc>';
        }

        return $xml.'</w:tr>';
    }

    private function paragraph(string $value, bool $bold, int $size): string
    {
        return '<w:p><w:r><w:rPr>'.($bold ? '<w:b/>' : '').'<w:color w:val="152347"/><w:sz w:val="'.$size.'"/></w:rPr>'
            .'<w:t xml:space="preserve">'.str_replace("\n", '</w:t><w:br/><w:t xml:space="preserve">', $this->escape($value)).'</w:t></w:r></w:p>';
    }

    private function contentTypes(array $parts): string
    {
        $xml = '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>';
        foreach ($parts as $path => $type) {
            $xml .= '<Override PartName="/'.$path.'" ContentType="application/vnd.openxmlformats-officedocument.'.$type.'"/>';
        }

        return $xml.'</Types>';
    }

    private function relationships(array $parts): string
    {
        $xml = '<Relationships xmlns="'.self::PACKAGE.'">';
        $id = 0;
        foreach ($parts as $type => $target) {
            $xml .= '<Relationship Id="rId'.++$id.'" Type="'.self::OFFICE.'/'.$type.'" Target="'.$target.'"/>';
        }

        return $xml.'</Relationships>';
    }

    private function escape(string $value): string
    {
        return htmlspecialchars(preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value) ?? '', ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

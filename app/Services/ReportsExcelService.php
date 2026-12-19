<?php

namespace App\Services;

use App\Models\LoaAttachment;
use App\Models\LoaRequest;
use Illuminate\Support\Collection;
use RuntimeException;

class ReportsExcelService
{
    /** @return list<string> */
    public const HEADERS = [
        'Control Number',
        'Student ID',
        'Last Name',
        'First Name',
        'Middle Name',
        'Full Name',
        'Email',
        'Program / Course',
        'Department',
        'Year Level',
        'Academic Year',
        'Semester',
        'Date Filed',
        'Effective Date',
        'Expected Return Date',
        'Status',
        'Returned Date',
        'Reason',
        'LOA Form PDF',
        'Certificate of Return PDF',
        'Uploaded PDF Attachments',
    ];

    /**
     * Generate a single standalone .xlsx Excel workbook containing report data
     * and native clickable hyperlinks directly to each record's PDFs.
     *
     * @param  Collection<int, LoaRequest>  $records
     * @return array{path: string, filename: string}
     */
    public function createWorkbook(Collection $records, ?string $academicYear = null, ?string $semester = null): array
    {
        if (! class_exists(\ZipArchive::class)) {
            throw new RuntimeException('ZIP extension is required to generate Excel (.xlsx) files.');
        }

        $aySlug = $this->safeSlug($academicYear ?: 'All-AY');
        $semSlug = $this->safeSlug($semester ?: 'All-Sem');
        $filename = "LOA-Records-{$aySlug}-{$semSlug}.xlsx";

        $base = tempnam(sys_get_temp_dir(), 'loa_xlsx_');
        if ($base === false) {
            throw new RuntimeException('Could not allocate temporary file for Excel export.');
        }
        @unlink($base);
        $xlsxPath = $base . '.xlsx';

        $rows = [];
        $hyperlinks = [];
        $rowNumber = 2;

        foreach ($records as $loa) {
            $mapped = $this->mapRecord($loa);
            $rows[] = $mapped['cells'];

            foreach ($mapped['links'] as $colIndex => $url) {
                $hyperlinks[] = [
                    'ref' => $this->columnLetters($colIndex) . $rowNumber,
                    'target' => $url,
                ];
            }

            $rowNumber++;
        }

        $this->writeXlsx($xlsxPath, $rows, $hyperlinks);

        return [
            'path' => $xlsxPath,
            'filename' => $filename,
        ];
    }

    /**
     * Map an LOA record to display cells and optional PDF hyperlink URLs keyed by 0-based column index.
     *
     * @return array{cells: list<string>, links: array<int, string>}
     */
    public function mapRecord(LoaRequest $loa): array
    {
        $links = [];

        $loaCell = match ($loa->status) {
            'submitted'    => 'Not yet approved',
            'rejected'     => 'Not applicable (Rejected)',
            'discontinued' => 'Not applicable (Discontinued)',
            'approved'     => 'Open LOA Form PDF',
            default        => 'Not available',
        };
        if ($loa->status === 'approved') {
            $links[18] = route('staff.loa.pdf', $loa);
        }

        $certCell = 'Not yet returned';
        if ($loa->returned_at !== null) {
            $certCell = 'Open Certificate of Return PDF';
            $links[19] = route('staff.loa.certificate', $loa);
        }

        $pdfAttachments = $loa->attachments
            ->filter(fn (LoaAttachment $att) => $this->isPdfAttachment($att))
            ->values();

        $attachCell = 'None';
        if ($pdfAttachments->count() === 1) {
            $att = $pdfAttachments->first();
            $attachCell = 'Open ' . ($att->original_name ?: 'attachment.pdf');
            $links[20] = route('staff.loa.attachment', [$loa, $att]);
        } elseif ($pdfAttachments->count() > 1) {
            $names = $pdfAttachments->pluck('original_name')->filter()->implode(', ');
            $attachCell = $pdfAttachments->count() . ' PDFs — Open LOA to download' . ($names !== '' ? ": {$names}" : '');
            $links[20] = route('staff.loa.show', $loa);
        }

        $statusText = match ($loa->status) {
            'approved'     => $loa->isOverdue() ? 'Exceeded Leave' : ($loa->returned_at ? 'Returned' : 'Approved'),
            'submitted'    => 'Under Review',
            'rejected'     => 'Rejected',
            'discontinued' => 'Discontinued',
            default        => ucfirst((string) $loa->status),
        };

        return [
            'cells' => [
                $loa->control_number ?? '',
                $loa->student_id ?? '',
                $loa->last_name ?? '',
                $loa->first_name ?? '',
                \App\Support\PersonName::normalizeMiddle($loa->middle_name) ?? '',
                (filled($loa->first_name) || filled($loa->last_name))
                    ? \App\Support\PersonName::compose($loa->first_name, $loa->middle_name, $loa->last_name)
                    : ($loa->full_name ?? ''),
                $loa->email ?? '',
                $loa->program?->name ?? '—',
                $loa->department?->name ?? '—',
                $loa->year_level ?? '—',
                $loa->academic_year ?? '—',
                $loa->semester?->label() ?? '—',
                $loa->submitted_at?->format('Y-m-d') ?? '—',
                $loa->start_date?->format('Y-m-d') ?? '—',
                $loa->return_date?->format('Y-m-d') ?? '—',
                $statusText,
                $loa->returned_at?->format('Y-m-d') ?? '',
                $loa->reason ?? '',
                $loaCell,
                $certCell,
                $attachCell,
            ],
            'links' => $links,
        ];
    }

    /**
     * @param  list<list<string>>  $rows
     * @param  list<array{ref: string, target: string}>  $hyperlinks
     */
    private function writeXlsx(string $path, array $rows, array $hyperlinks): void
    {
        $hyperlinkCells = [];
        $relsXmlEntries = [];
        $hyperlinkXmlEntries = [];
        foreach ($hyperlinks as $i => $link) {
            $rId = 'rId' . ($i + 1);
            $hyperlinkCells[$link['ref']] = true;
            $target = $this->xmlEscape($link['target']);
            $relsXmlEntries[] = '<Relationship Id="' . $rId . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/hyperlink" Target="' . $target . '" TargetMode="External"/>';
            $hyperlinkXmlEntries[] = '<hyperlink ref="' . $link['ref'] . '" r:id="' . $rId . '"/>';
        }

        $colWidths = [24, 15, 18, 18, 16, 26, 28, 34, 30, 14, 15, 16, 13, 14, 18, 16, 14, 38, 26, 30, 38];
        $colsXml = '<cols>';
        foreach ($colWidths as $idx => $w) {
            $colNum = $idx + 1;
            $colsXml .= '<col min="' . $colNum . '" max="' . $colNum . '" width="' . $w . '" customWidth="1"/>';
        }
        $colsXml .= '</cols>';

        $sheetDataXml = '<sheetData>';
        $sheetDataXml .= $this->buildRowXml(1, self::HEADERS, 1, []);
        foreach ($rows as $idx => $row) {
            $sheetDataXml .= $this->buildRowXml($idx + 2, $row, 0, $hyperlinkCells);
        }
        $sheetDataXml .= '</sheetData>';

        $hyperlinksXml = $hyperlinkXmlEntries !== []
            ? '<hyperlinks>' . implode('', $hyperlinkXmlEntries) . '</hyperlinks>'
            : '';

        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . $colsXml
            . $sheetDataXml
            . $hyperlinksXml
            . '</worksheet>';

        $stylesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="3">'
            . '<font><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            . '<font><u/><sz val="11"/><color rgb="FF0563C1"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="3">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF4A0E18"/><bgColor indexed="64"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="3">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '</cellXfs>'
            . '</styleSheet>';

        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not generate Excel workbook.');
        }

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>');

        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>');

        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="LOA Records" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>');

        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>');

        $zip->addFromString('xl/styles.xml', $stylesXml);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);

        if ($relsXmlEntries !== []) {
            $zip->addFromString(
                'xl/worksheets/_rels/sheet1.xml.rels',
                '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . implode('', $relsXmlEntries)
                . '</Relationships>'
            );
        }

        $zip->close();
    }

    /**
     * @param  list<string>  $cells
     * @param  array<string, true>  $hyperlinkCells
     */
    private function buildRowXml(int $rowNum, array $cells, int $defaultStyle, array $hyperlinkCells): string
    {
        $xml = '<row r="' . $rowNum . '">';
        foreach ($cells as $colIndex => $value) {
            $colRef = $this->columnLetters($colIndex) . $rowNum;
            $style = isset($hyperlinkCells[$colRef]) ? 2 : $defaultStyle;
            $styleAttr = $style > 0 ? ' s="' . $style . '"' : '';
            $escaped = $this->xmlEscape($value);
            $xml .= '<c r="' . $colRef . '"' . $styleAttr . ' t="inlineStr"><is><t xml:space="preserve">' . $escaped . '</t></is></c>';
        }
        $xml .= '</row>';

        return $xml;
    }

    private function columnLetters(int $index): string
    {
        $letters = '';
        $num = $index + 1;
        while ($num > 0) {
            $mod = ($num - 1) % 26;
            $letters = chr(65 + $mod) . $letters;
            $num = intdiv($num - 1, 26);
        }

        return $letters;
    }

    private function xmlEscape(string $value): string
    {
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', ' ', $value) ?? $value;

        return htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function safeSlug(string $value): string
    {
        $slug = preg_replace('/[^A-Za-z0-9._-]+/', '-', trim($value)) ?? 'export';

        return trim($slug, '-') ?: 'export';
    }

    private function isPdfAttachment(LoaAttachment $attachment): bool
    {
        if (strtolower((string) $attachment->mime_type) === 'application/pdf') {
            return true;
        }

        return str_ends_with(strtolower((string) $attachment->original_name), '.pdf')
            || str_ends_with(strtolower((string) $attachment->path), '.pdf');
    }
}
